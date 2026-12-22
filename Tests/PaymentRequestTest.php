<?php

namespace Axepta\Tests;

require_once __DIR__.'/PaymentTestCase.php';

use Axepta\Util\Axepta as AxeptaPayment;
use Thelia\Model\Order;

final class PaymentRequestTest extends PaymentTestCase
{
    public function testTheRequestCarriesTheMacOfItsAmount(): void
    {
        $fields = $this->sentFields(new Order(total: 42.0));

        self::assertSame('4200', $fields['Amount']);
        self::assertSame(
            hash_hmac('sha256', '*'.$fields['TransID'].'*'.self::MERCHANT_ID.'*4200*EUR', self::HMAC_KEY),
            $fields['MAC'] ?? null
        );
    }

    /**
     * The samples of https://docs.axepta.bnpparibas/display/DOCBNP/HMAC+Authentication+%28Request%29.
     */
    public function testTheSamplesOfTheBankDocumentationAreSignedAlike(): void
    {
        $samples = [
            ['TID-4453732122167114558', 1234, '0522F1AF6A88597D396A5A877499F3C9087EBCF103B1B47D7E4D13421CC7EA36'],
            ['100000001', 11, '0A125E070BD4D7AE614BCB2D5A48FB80E1C4441E262A1024AE7F2A1819052A6F'],
        ];

        foreach ($samples as [$transId, $amount, $mac]) {
            $request = new AxeptaPayment('mySecret');
            $request->setMerchantID('YourMerchantID');
            $request->setTransID($transId);
            $request->setAmount($amount);
            $request->setCurrency('EUR');
            $request->setOrderDesc('Test:0000');

            // Lower case, as versions 1.0.0 to 2.0.3 sent it.
            self::assertSame(strtolower($mac), $request->getShaSign());
        }
    }

    /**
     * Expected value computed with "openssl enc -bf-ecb -nopad", the plain text being completed with NUL bytes.
     */
    public function testTheRequestIsEncryptedAsOpensslDoes(): void
    {
        $shop = new AxeptaPayment('');
        $shop->bf_set_key(self::CRYPT_KEY);

        self::assertSame('4c1914dcfc2a175a66e25f108b67bd24', bin2hex($shop->encrypt($shop->expand('Amount=1999&Cur'))));
    }

    public function testTheAmountIsRoundedToTheCent(): void
    {
        // 19.99 * 100 is 1998.9999... in floating point.
        self::assertSame('1999', $this->sentFields(new Order(total: 19.99))['Amount']);
    }

    public function testAnotherAmountOrCurrencyDoesNotPayTheOrder(): void
    {
        foreach ([['Amount' => '100'], ['Amount' => '4200', 'Currency' => 'JPY'], ['Amount' => '42.00']] as $fields) {
            $order = new Order(total: 42.0);

            self::assertSame('mismatch', $this->process($order, $this->signedAnswer('OK', $fields)));
            self::assertSame('not_paid', $order->status);
        }
    }

    public function testTheAmountOfTheOrderPaysIt(): void
    {
        foreach ([['Amount' => '1999', 'Currency' => 'EUR'], ['Amount' => '1998', 'Currency' => 'eur'], []] as $fields) {
            $order = new Order(total: 19.99);

            self::assertSame('success', $this->process($order, $this->signedAnswer('OK', $fields)));
            self::assertSame('paid', $order->status);
        }
    }

    private function sentFields(Order $order): array
    {
        [, $data] = $this->service()->createPaymentData($order);

        $bank = new AxeptaPayment('');
        $bank->bf_set_key(self::CRYPT_KEY);
        parse_str(substr($bank->decrypt(hex2bin($data['Data'])), 0, $data['Len']), $fields);

        return $fields;
    }
}
