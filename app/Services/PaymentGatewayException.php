<?php

declare(strict_types=1);

namespace QualitySystem\Services;

/** The provider refused or did not answer. The message is a text key, never the answer itself. */
final class PaymentGatewayException extends \RuntimeException {}
