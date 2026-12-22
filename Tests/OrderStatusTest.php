<?php

namespace Axepta\Tests;

require_once __DIR__.'/PaymentTestCase.php';

use Axepta\Controller\NotificationController;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\Order;
use Thelia\Module\RedirectedTo;

final class OrderStatusTest extends PaymentTestCase
{
    public function testAnAcceptedPaymentPaysAnOrderAwaitingIt(): void
    {
        self::assertSame(['success', 'paid'], $this->answer('OK', new Order()));
        self::assertSame(['success', 'paid'], $this->answer('AUTHORIZED', new Order()));
    }

    public function testAPaymentMadeAfterTheCustomerCancelledIsKept(): void
    {
        self::assertSame(['success', 'paid'], $this->answer('OK', new Order('canceled')));
    }

    public function testTheSameAnswerSentAgainLeavesTheOrderAsItIs(): void
    {
        foreach (['paid', 'processing', 'sent'] as $status) {
            self::assertSame(['success', $status], $this->answer('OK', new Order($status, invoiceDate: '2026-01-01')));
        }

        foreach (['canceled', 'refunded', 'custom'] as $status) {
            self::assertSame(['ignored', $status], $this->answer('OK', new Order($status, invoiceDate: '2026-01-01')));
        }
    }

    public function testARefusedPaymentCancelsOnlyAnUnpaidOrder(): void
    {
        self::assertSame(['failure', 'canceled'], $this->answer('FAILED', new Order()));

        foreach (['paid', 'processing', 'sent', 'refunded'] as $status) {
            self::assertSame(['failure', $status], $this->answer('FAILED', new Order($status, invoiceDate: '2026-01-01')));
        }
    }

    public function testAPaymentThatIsNotFinalChangesNothing(): void
    {
        foreach (['PENDING', 'AUTHORIZE_REQUEST'] as $status) {
            self::assertSame(['pending', 'not_paid'], $this->answer($status, new Order()));
        }
    }

    public function testTheCustomerCancelsOnlyAnUnpaidAxeptaOrder(): void
    {
        self::assertSame('canceled', $this->cancel(new Order()));

        foreach (['paid', 'processing', 'sent', 'refunded'] as $status) {
            self::assertSame($status, $this->cancel(new Order($status)));
        }

        self::assertSame('not_paid', $this->cancel(new Order(paymentModuleId: 12)));
    }

    public function testACustomerCannotCancelTheOrderOfAnother(): void
    {
        $order = new Order(customerId: 8);

        try {
            $this->cancel($order);
            self::fail('The order of another customer was cancelled.');
        } catch (\InvalidArgumentException) {
            self::assertSame('not_paid', $order->status);
        }
    }

    private function answer(string $status, Order $order): array
    {
        return [$this->process($order, $this->signedAnswer($status)), $order->status];
    }

    private function cancel(Order $order): string
    {
        Order::$stored = $order;
        $request = Request::create('/axepta/cancel/1234');
        $request->setSession(new class() extends \Symfony\Component\HttpFoundation\Session\Session {
            public function getCustomerUser()
            {
                return new class() {
                    public function getId()
                    {
                        return 7;
                    }
                };
            }
        });

        try {
            (new NotificationController())->cancelPaymentAction(1234, $this->dispatcher, $request);
        } catch (RedirectedTo) {
        }

        return $order->status;
    }
}
