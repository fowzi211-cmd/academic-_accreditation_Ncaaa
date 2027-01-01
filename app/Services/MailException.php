<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use RuntimeException;

/** Why a message was not accepted. The message is a key of the interface texts. */
final class MailException extends RuntimeException
{
    /**
     * @param bool $everyone the server itself is the problem, so trying the next person is useless
     * @param bool $maybeSent the connection broke after the message was handed over, so a second try could arrive twice
     */
    public function __construct(string $key, public readonly bool $everyone, public readonly bool $maybeSent = false, int $code = 0)
    {
        parent::__construct($key, $code);
    }
}
