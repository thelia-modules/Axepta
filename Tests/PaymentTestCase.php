<?php

namespace Axepta\Tests;

require_once __DIR__.'/stubs.php';

use Axepta\Axepta;
use Axepta\Service\PaymentService;
use Axepta\Util\Axepta as AxeptaPayment;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Event\Order\OrderEvent;
use Thelia\Core\Event\TheliaEvents;
use Thelia\Log\Tlog;
use Thelia\Model\Order;

/**
 * Keys are the public demonstration keys of the Axepta documentation, never the shop's.
 */
abstract class PaymentTestCase extends TestCase
{
    protected const HMAC_KEY = '4n!BmF3_?9oJ2Q*z(iD7q6[RSb5)a]A8';
    protected const CRYPT_KEY = 'Tc5*2D_xs7B[6E?w';
    protected const MERCHANT_ID = 'BNP_DEMO_AXEPTA';
    protected const TRANS_ID = '17345678901234';

    protected Tlog $log;
    protected EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        Axepta::$configuration = [
            Axepta::HMAC => self::HMAC_KEY,
            Axepta::CRYPT_KEY => self::CRYPT_KEY,
            Axepta::MERCHANT_ID => self::MERCHANT_ID,
            Axepta::MODE => 'TEST',
        ];
        $this->log = new Tlog();
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addListener(TheliaEvents::ORDER_UPDATE_STATUS, static function (OrderEvent $event): void {
            $event->getOrder()->status = $event->getStatus();
        });
    }

    protected function service(): PaymentService
    {
        return new PaymentService(new RequestStack(), $this->dispatcher);
    }

    protected function process(Order $order, array $parameters, ...$options): string
    {
        Order::$stored = $order;

        return $this->service()->processNotification($parameters, $this->log, $found, $paymentResponse, ...$options);
    }

    protected function signedAnswer(string $status, array $fields = [], string $key = self::HMAC_KEY): array
    {
        $code = \in_array($status, ['OK', 'AUTHORIZED'], true) ? '00000000' : '22720040';
        $mac = hash_hmac('sha256', implode('*', ['abc', self::TRANS_ID, self::MERCHANT_ID, $status, $code]), $key);

        return $this->encrypt([
            'mid' => self::MERCHANT_ID, 'PayID' => 'abc', 'TransID' => self::TRANS_ID, 'Status' => $status, 'Code' => $code,
            'Description' => 'text',
        ] + $fields + ['MAC' => $mac]);
    }

    protected function encrypt(array $fields, string $padding = ''): array
    {
        $plain = implode('&', array_map(static fn ($name, $value) => $name.'='.$value, array_keys($fields), $fields)).$padding;
        $bank = new AxeptaPayment('');
        $bank->bf_set_key(self::CRYPT_KEY);

        return ['Data' => bin2hex($bank->encrypt($bank->expand($plain))), 'Len' => (string) \strlen($plain)];
    }
}
