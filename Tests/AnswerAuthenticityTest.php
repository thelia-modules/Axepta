<?php

namespace Axepta\Tests;

require_once __DIR__.'/PaymentTestCase.php';

use Axepta\Axepta;
use Axepta\Controller\NotificationController;
use Axepta\Util\Axepta as AxeptaPayment;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\Order;

final class AnswerAuthenticityTest extends PaymentTestCase
{
    /**
     * The two samples of https://docs.axepta.bnpparibas/display/DOCBNP/HMAC+Authentication+%28Notify%29.
     */
    public function testTheSamplesOfTheBankDocumentationAreValid(): void
    {
        $samples = [
            ['AUTHORIZED', '00000000', 'F1DE7608013C1E3FD3CC9964A049E26703137C0A6F29448545C700B4695EABE5'],
            ['FAILED', '22720040', '1D9A8AAA306316359B8192070237670950DB77073F9F34ED7EB483D9B59DE1DD'],
        ];

        foreach ($samples as [$status, $code, $mac]) {
            foreach ([$mac, strtolower($mac)] as $receivedMac) {
                foreach (['mid', 'MID', 'MerchantID'] as $merchantField) {
                    $answer = new AxeptaPayment('mySecret');
                    $answer->setResponse([
                        'PayID' => '7bbb448155234d8cbee323778952ce28', 'TransID' => 'TID-12033175321270170232',
                        $merchantField => 'YourMerchantID', 'Status' => $status, 'Code' => $code, 'MAC' => $receivedMac,
                    ]);

                    self::assertTrue($answer->isValid());
                }
            }
        }
    }

    public function testAWrongMacIsRefusedHoweverOftenItIsChecked(): void
    {
        $answer = new AxeptaPayment(self::HMAC_KEY);
        $answer->setResponse(['TransID' => self::TRANS_ID, 'Status' => 'OK', 'MAC' => 'anything']);

        self::assertFalse($answer->isValid());
        self::assertFalse($answer->isValid());
        self::assertSame('anything', $answer->parameters['MAC']);
    }

    public function testAnAnswerWithoutProofChangesNothing(): void
    {
        $unsigned = ['mid' => self::MERCHANT_ID, 'TransID' => self::TRANS_ID, 'Code' => '00000000', 'PCNr' => '4111222233334444'];
        $answers = [
            $this->signedAnswer('OK', ['PCNr' => '4111222233334444'], 'another key'),
            $this->signedAnswer('FAILED', [], 'another key'),
            $this->encrypt($unsigned + ['Status' => 'OK']),
            $unsigned + ['Status' => 'OK'],
            $unsigned + ['Status' => 'FAILED', 'MAC' => ''],
            $unsigned + ['Status' => 'OK', 'MAC' => ['anything']],
        ];

        foreach ($answers as $parameters) {
            $order = new Order();

            self::assertSame('invalid', $this->process($order, $parameters));
            self::assertSame('not_paid', $order->status);
        }

        self::assertStringContainsString('ERROR Axepta answer ignored for order ORD000000001234', implode("\n", $this->log->lines));
        self::assertStringNotContainsString('4111222233334444', implode("\n", $this->log->lines));
    }

    public function testNothingIsValidWithoutAConfiguredKey(): void
    {
        $answer = new AxeptaPayment(null);
        $answer->setResponse(['TransID' => 'a', 'Status' => 'OK', 'MAC' => hash_hmac('sha256', '*a**OK*', '')]);

        self::assertFalse($answer->isValid());
    }

    public function testAKeyThatAnyoneKnowsProvesNothing(): void
    {
        foreach (['TEST' => '', 'PRODUCTION' => self::HMAC_KEY] as $mode => $key) {
            Axepta::$configuration[Axepta::MODE] = $mode;
            Axepta::$configuration[Axepta::HMAC] = $key;
            $this->log->lines = [];
            $order = new Order();

            self::assertSame('invalid', $this->process($order, $this->signedAnswer('OK', [], $key)));
            self::assertSame('not_paid', $order->status);
            self::assertSame(['ERROR Axepta answer ignored for order ORD000000001234: '.AxeptaPayment::UNUSABLE_KEY_MESSAGE], $this->log->lines);
        }

        Axepta::$configuration[Axepta::HMAC] = 'the key of the shop';
        $order = new Order();

        self::assertSame('success', $this->process($order, $this->signedAnswer('OK', [], 'the key of the shop')));
        self::assertSame('paid', $order->status);
    }

    public function testThePaddingOfTheLastBlockIsNotPartOfTheMac(): void
    {
        $mac = hash_hmac('sha256', 'abc*'.self::TRANS_ID.'*'.self::MERCHANT_ID.'*OK*00000000', self::HMAC_KEY);

        for ($spaces = 0; $spaces < 8; ++$spaces) {
            $order = new Order();
            // No merchant ID: the bank does not always send it back.
            $parameters = $this->encrypt(['PayID' => 'abc', 'TransID' => self::TRANS_ID, 'Status' => 'OK', 'Code' => '00000000', 'MAC' => $mac], str_repeat(' ', $spaces));

            self::assertSame('success', $this->process($order, $parameters));
            self::assertSame('paid', $order->status);
        }
    }

    public function testUnreadableDataIsNotAnAnswer(): void
    {
        foreach (['zz', '00', '00112233445566ff', ['a']] as $data) {
            try {
                $this->process(new Order(), ['Data' => $data]);
                self::fail('An unreadable answer was processed.');
            } catch (\Thelia\Exception\TheliaProcessException) {
                self::assertSame('not_paid', Order::$stored->status);
            }
        }
    }

    public function testTheAnswerToACallMadeByTheShopNeedsNoMac(): void
    {
        $answer = $this->encrypt(['PayID' => 'abc', 'TransID' => self::TRANS_ID, 'Status' => 'AUTHORIZED', 'Code' => '00000000']);

        self::assertSame('success', $this->process(new Order(), $answer, self::TRANS_ID));
        self::assertSame('invalid', $this->process(new Order(), $answer, 'another-transaction'));
        self::assertSame('invalid', $this->process(new Order(), $this->signedAnswer('OK', [], 'another key'), self::TRANS_ID));
    }

    public function testTheMessageOfAnUnprovenAnswerIsNotShown(): void
    {
        Order::$stored = new Order();
        $request = Request::create('/axepta/notification', 'GET', ['TransID' => self::TRANS_ID, 'Status' => 'FAILED', 'Code' => '1', 'Description' => 'Call 555', 'MAC' => 'x']);
        $request->setSession(new class() extends \Symfony\Component\HttpFoundation\Session\Session {
            public function getCustomerUser()
            {
                return new \stdClass();
            }
        });

        $this->expectExceptionMessage('failure: Your payment could not be verified');
        (new NotificationController())->notificationAction($request, $this->service());
    }
}
