<?php

/*
 * The few Thelia classes the payment code calls, reduced to what it reads, so that the tests run without a shop.
 */

namespace Thelia\Core\Event\Order {
    class OrderEvent
    {
        private $status;

        public function __construct(private $order)
        {
        }

        public function getOrder()
        {
            return $this->order;
        }

        public function setStatus($status)
        {
            $this->status = $status;

            return $this;
        }

        public function getStatus()
        {
            return $this->status;
        }
    }
}

namespace Thelia\Core\Event {
    class TheliaEvents
    {
        public const ORDER_UPDATE_STATUS = 'action.order.updateStatus';
    }
}

namespace Thelia\Core\HttpFoundation {
    class Request extends \Symfony\Component\HttpFoundation\Request
    {
    }
}

namespace Thelia\Core\Translation {
    class Translator
    {
        public static function getInstance()
        {
            return new self();
        }

        public function trans($message, array $parameters = [], $domain = null)
        {
            return strtr($message, $parameters);
        }
    }
}

namespace Thelia\Exception {
    class TheliaProcessException extends \RuntimeException
    {
    }
}

namespace Thelia\Log {
    class Tlog
    {
        public array $lines = [];

        public function addInfo($line): void
        {
            $this->lines[] = 'INFO '.$line;
        }

        public function addError($line): void
        {
            $this->lines[] = 'ERROR '.$line;
        }
    }
}

namespace Thelia\Tools {
    class URL
    {
        public static function getInstance()
        {
            return new self();
        }

        public function absoluteUrl($path)
        {
            return 'https://shop.test'.$path;
        }
    }

    class MoneyFormat
    {
        public static function getInstance($request)
        {
            return new self();
        }

        public function format($number, $decimals)
        {
            return number_format($number, $decimals);
        }
    }
}

namespace Thelia\Model {
    class Order
    {
        public static ?self $stored = null;

        public function __construct(
            public string $status = 'not_paid',
            public float $total = 19.99,
            public ?string $invoiceDate = null,
            public int $paymentModuleId = 42,
            public int $customerId = 7,
            public string $transactionRef = '17345678901234'
        ) {
        }

        public function getId()
        {
            return 1234;
        }

        public function getRef()
        {
            return 'ORD000000001234';
        }

        public function getTransactionRef()
        {
            return $this->transactionRef;
        }

        public function getInvoiceDate()
        {
            return $this->invoiceDate;
        }

        public function getPaymentModuleId()
        {
            return $this->paymentModuleId;
        }

        public function getCustomerId()
        {
            return $this->customerId;
        }

        public function getTotalAmount()
        {
            return $this->total;
        }

        public function getCurrency()
        {
            return new class() {
                public function getCode()
                {
                    return 'EUR';
                }
            };
        }

        public function getCustomer()
        {
            return new class() {
                public function getFirstname()
                {
                    return 'Jean';
                }

                public function getLastname()
                {
                    return 'Dupont';
                }

                public function getRef()
                {
                    return 'CUS1';
                }

                public function getTitleId()
                {
                    return 1;
                }

                public function getEmail()
                {
                    return 'jean@example.com';
                }
            };
        }

        public function isNotPaid($exact = true)
        {
            return $this->status === 'not_paid';
        }

        public function isPaid($exact = true)
        {
            return \in_array($this->status, $exact ? ['paid'] : ['paid', 'processing', 'sent'], true);
        }

        public function isCancelled($exact = true)
        {
            return $this->status === 'canceled';
        }
    }

    class OrderQuery
    {
        private $transactionRef;

        public static function create()
        {
            return new self();
        }

        public function filterByTransactionRef($transactionRef)
        {
            $this->transactionRef = $transactionRef;

            return $this;
        }

        public function findOne()
        {
            return Order::$stored?->transactionRef === $this->transactionRef ? Order::$stored : null;
        }

        public function findPk($id)
        {
            return Order::$stored;
        }
    }

    class OrderStatusQuery
    {
        public function __construct(private string $code)
        {
        }

        public static function getPaidStatus()
        {
            return new self('paid');
        }

        public static function getCancelledStatus()
        {
            return new self('canceled');
        }

        public function getId()
        {
            return $this->code;
        }
    }
}

namespace Thelia\Module {
    class RedirectedTo extends \RuntimeException
    {
    }

    abstract class BasePaymentModuleController
    {
        protected function getLog()
        {
            return new \Thelia\Log\Tlog();
        }

        protected function getOrder($orderId)
        {
            return \Thelia\Model\OrderQuery::create()->findPk($orderId);
        }

        public function redirectToSuccessPage($orderId): void
        {
            throw new RedirectedTo('success');
        }

        public function redirectToFailurePage($orderId, $message): void
        {
            throw new RedirectedTo('failure: '.$message);
        }
    }
}

namespace Cocur\Slugify {
    class Slugify
    {
        public function slugify($string, $separator)
        {
            return strtolower($string);
        }
    }
}

namespace Axepta {
    class Axepta
    {
        public const DOMAIN_NAME = 'axepta';
        public const MERCHANT_ID = 'merchant_id';
        public const HMAC = 'hmac';
        public const CRYPT_KEY = 'crypt_key';
        public const MODE = 'run_mode';
        public const LOG_AXCEPTA_RESPONSE = 'log_axcepta_response';
        public const PAYMENT_FEATURE = 'active_payment_feature';
        public const PAYMENT_FEATURE_UNIQUE = 'unique';

        public static array $configuration = [];

        public static function getConfigValue($name, $default = null)
        {
            return self::$configuration[$name] ?? $default;
        }

        public static function getModuleId()
        {
            return 42;
        }

        public static function isSubscriptionMode(): bool
        {
            return false;
        }
    }
}

namespace {
    foreach (['Util/Blowfish', 'Util/Axepta', 'Service/PaymentService', 'Controller/NotificationController'] as $file) {
        require_once __DIR__.'/../'.$file.'.php';
    }
}
