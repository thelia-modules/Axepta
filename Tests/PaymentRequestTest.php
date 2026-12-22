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
            strtoupper(hash_hmac('sha256', '*'.$fields['TransID'].'*'.self::MERCHANT_ID.'*4200*EUR', self::HMAC_KEY)),
            $fields['MAC'] ?? null
        );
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
