<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use PDOException;
use QualitySystem\Domain\Payment\PaymentRequestRules as Rules;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Support\SecretBox;
use RuntimeException;

/**
 * Payment requests paid on Moyasar's own page, so no card details reach this platform.
 * A request counts as paid only after Moyasar itself is asked about it.
 */
final class PaymentRequestService
{
    private const SECONDS_BETWEEN_CHECKS = 10;

    public function __construct(private readonly PDO $pdo) {}

    public function settings(): array
    {
        $row = $this->pdo->query('SELECT * FROM payment_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['ready' => ($row['provider'] ?? '') === 'moyasar' && (int)($row['is_enabled'] ?? 0) === 1, 'provider' => $row['provider'] ?? '', 'mode' => $row['mode'] ?? 'test', 'currency' => $row['currency'] ?? 'SAR', 'public_address' => $row['public_address'] ?? '', 'row' => $row];
    }

    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM payment_requests ORDER BY id DESC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function byId(int $id): array
    {
        return $this->find('id', $id);
    }

    public function byToken(string $token): array
    {
        return $this->find('token', $token);
    }

    public function create(array $input, string $userName): int
    {
        $settings = $this->settings();
        if (!$settings['ready']) throw new DocumentValidationException([['error_pay_off']]);
        [$values, $problems] = Rules::read($input, $settings['currency'], date('Y-m-d'));
        $formKey = is_string($input['form_key'] ?? null) ? $input['form_key'] : '';
        if (!preg_match('/^[a-f0-9]{40}$/D', $formKey)) $problems[] = ['error_pay_form'];
        if ($problems) throw new DocumentValidationException($problems);
        $client = $this->client($settings['mode']);

        // Stored first: pressing the button twice finds the same form key and creates nothing.
        $token = bin2hex(random_bytes(20));
        $values += ['token' => $token, 'form_key' => $formKey, 'currency' => $settings['currency'], 'provider' => 'moyasar', 'mode' => $settings['mode'], 'created_by_name' => $userName, 'created_at' => date('Y-m-d H:i:s')];
        $columns = array_keys($values);
        try {
            $this->pdo->prepare('INSERT INTO payment_requests (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($values);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? 0) === 1062) throw new DocumentValidationException([['error_pay_form']]);
            throw $error;
        }
        $id = (int)$this->pdo->lastInsertId();

        $invoice = ['amount' => $values['amount_minor'], 'currency' => $values['currency'], 'description' => $values['description'], 'metadata' => ['request' => (string)$id]];
        if ($values['expires_on'] !== null) $invoice['expired_at'] = (new \DateTimeImmutable($values['expires_on'] . ' 23:59:59'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
        if ($settings['public_address'] !== '') {
            $page = $settings['public_address'] . '/pay/' . $token;
            $invoice += ['success_url' => $page, 'back_url' => $page, 'callback_url' => $page . '/notice'];
        }
        try {
            $answer = $client->create($invoice);
            $reference = is_string($answer['id'] ?? null) ? $answer['id'] : '';
            $url = self::checkoutAddress($answer['url'] ?? null);
            if (!preg_match('/^[A-Za-z0-9-]{8,64}$/D', $reference) || $url === null || !self::matches($values, $answer)) throw new PaymentGatewayException('error_pay_answer');
        } catch (PaymentGatewayException $error) {
            $this->pdo->prepare('UPDATE payment_requests SET problem = ? WHERE id = ?')->execute([$error->getMessage(), $id]);
            AuditLogger::record($this->pdo, 'payment_request_failed', 'denied', 'Payment', ['problem' => $error->getMessage()], 'payment_request', $id);
            throw new DocumentValidationException([[$error->getMessage()]]);
        }
        $this->pdo->prepare("UPDATE payment_requests SET provider_reference = ?, checkout_url = ?, status = 'initiated', checked_at = ? WHERE id = ?")->execute([$reference, $url, date('Y-m-d H:i:s'), $id]);
        AuditLogger::record($this->pdo, 'payment_request_created', 'allowed', 'Payment', ['amount_minor' => $values['amount_minor'], 'currency' => $values['currency'], 'mode' => $settings['mode']], 'payment_request', $id);
        return $id;
    }

    /** Asks Moyasar about a request and stores the answer. @throws PaymentGatewayException */
    public function refresh(array $request): array
    {
        if ($request['provider_reference'] === null) return $request;
        return $this->store($request, $this->client($request['mode'])->show($request['provider_reference']));
    }

    /** For pages open to everyone: unsettled requests only, and not more often than every few seconds. */
    public function refreshForVisitor(array $request, int $seconds = self::SECONDS_BETWEEN_CHECKS): array
    {
        if ($request['provider_reference'] === null || in_array($request['status'], Rules::SETTLED, true)) return $request;
        // Claimed with one update, so that many visitors at once still cause one question.
        $claim = $this->pdo->prepare('UPDATE payment_requests SET checked_at = :now WHERE id = :id AND (checked_at IS NULL OR checked_at <= :before)');
        $claim->execute(['now' => date('Y-m-d H:i:s'), 'id' => $request['id'], 'before' => date('Y-m-d H:i:s', time() - $seconds)]);
        return $claim->rowCount() === 1 ? $this->refresh($request) : $request;
    }

    public function cancel(array $request): array
    {
        $request = $this->refresh($request);
        if ($request['provider_reference'] === null || !in_array($request['status'], Rules::OPEN, true)) throw new DocumentValidationException([['error_pay_not_open']]);
        $this->client($request['mode'])->cancel($request['provider_reference']);
        $request = $this->refresh($request);
        AuditLogger::record($this->pdo, 'payment_request_cancelled', 'allowed', 'Payment', ['status' => $request['status']], 'payment_request', $request['id']);
        return $request;
    }

    private function store(array $request, array $answer): array
    {
        $status = is_string($answer['status'] ?? null) ? $answer['status'] : '';
        if (($answer['id'] ?? null) !== $request['provider_reference'] || !in_array($status, Rules::STATUSES, true) || !self::matches($request, $answer)) {
            AuditLogger::record($this->pdo, 'payment_answer_mismatch', 'denied', 'Payment', [], 'payment_request', $request['id']);
            $this->pdo->prepare("UPDATE payment_requests SET problem = 'error_pay_answer' WHERE id = ?")->execute([$request['id']]);
            throw new PaymentGatewayException('error_pay_answer');
        }
        $this->pdo->beginTransaction();
        try {
            $locked = $this->pdo->prepare('SELECT status FROM payment_requests WHERE id = ? FOR UPDATE');
            $locked->execute([$request['id']]);
            $before = (string)$locked->fetchColumn();
            $after = Rules::next($before, $status);
            $now = date('Y-m-d H:i:s');
            $this->pdo->prepare('UPDATE payment_requests SET status = :status, problem = NULL, checked_at = :checked, paid_at = COALESCE(paid_at, :paid) WHERE id = :id')->execute(['status' => $after, 'checked' => $now, 'paid' => $after === 'paid' ? $now : null, 'id' => $request['id']]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        if ($after !== $before) AuditLogger::record($this->pdo, 'payment_status_changed', 'allowed', 'Payment', ['from' => $before, 'to' => $after], 'payment_request', $request['id']);
        return $this->byId((int)$request['id']);
    }

    private static function matches(array $request, array $answer): bool
    {
        return ($answer['amount'] ?? null) === (int)$request['amount_minor'] && ($answer['currency'] ?? null) === $request['currency'];
    }

    /** Only a page of Moyasar may be shown as the place to pay. */
    private static function checkoutAddress(mixed $url): ?string
    {
        if (!is_string($url) || strlen($url) > 480 || filter_var($url, FILTER_VALIDATE_URL) === false) return null;
        $url = preg_replace('#^http://#i', 'https://', $url);
        return preg_match('#^https://(?:[a-z0-9-]+\.)*moyasar\.com/#Di', $url) ? $url : null;
    }

    private function client(string $mode): MoyasarClient
    {
        $row = $this->settings()['row'];
        $sealed = ($row['provider'] ?? '') === 'moyasar' ? ($row[$mode . '_secret_key'] ?? null) : null;
        $key = $sealed === null ? null : SecretBox::forPurpose('payment-settings')?->open($sealed, $mode . '_secret_key');
        if ($key === null) throw new PaymentGatewayException('error_pay_no_key');
        return new MoyasarClient($key);
    }

    private function find(string $column, int|string $value): array
    {
        $found = $this->pdo->prepare("SELECT * FROM payment_requests WHERE $column = ?");
        $found->execute([$value]);
        return $found->fetch(PDO::FETCH_ASSOC) ?: throw new RuntimeException('Not found.', 404);
    }
}
