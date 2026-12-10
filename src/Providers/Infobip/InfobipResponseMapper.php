<?php

declare(strict_types=1);

namespace ExcelleInsights\Sms\Providers\Infobip;

class InfobipResponseMapper
{
    /**
     * Status groups that mean Infobip accepted the message for delivery.
     */
    private const ACCEPTED_GROUPS = ['ACCEPTED', 'PENDING', 'DELIVERED'];

    /**
     * @param array<string, mixed> $response
     *
     * @return array<int, array<string, mixed>>
     */
    public function extractMessages(array $response): array
    {
        $messages = $response['messages'] ?? [];

        if (!is_array($messages)) {
            return [];
        }

        return array_values(array_filter($messages, 'is_array'));
    }

    /**
     * @param array<string, mixed> $message
     */
    public function isAccepted(array $message): bool
    {
        $status = $message['status'] ?? null;

        if (!is_array($status)) {
            return false;
        }

        $group = strtoupper((string) ($status['groupName'] ?? ''));

        if ($group !== '') {
            return in_array($group, self::ACCEPTED_GROUPS, true);
        }

        $name = strtoupper((string) ($status['name'] ?? ''));

        return str_starts_with($name, 'ACCEPTED')
            || str_starts_with($name, 'PENDING')
            || str_starts_with($name, 'DELIVERED');
    }

    /**
     * @param array<string, mixed> $message
     */
    public function getMessageId(array $message): ?string
    {
        $messageId = $message['messageId'] ?? null;

        if ($messageId === null || $messageId === '') {
            return null;
        }

        return (string) $messageId;
    }

    /**
     * @param array<string, mixed> $message
     */
    public function isPermanentError(array $message): bool
    {
        $error = $message['error'] ?? null;

        return is_array($error) && (bool) ($error['permanent'] ?? false);
    }

    /**
     * @param array<string, mixed> $message
     */
    public function getMessageError(array $message): string
    {
        $error = $message['error'] ?? null;
        $status = $message['status'] ?? null;

        if (is_array($error)) {
            foreach (['description', 'name'] as $key) {
                if (isset($error[$key]) && $error[$key] !== '') {
                    return (string) $error[$key];
                }
            }
        }

        if (is_array($status)) {
            foreach (['description', 'name'] as $key) {
                if (isset($status[$key]) && $status[$key] !== '') {
                    return (string) $status[$key];
                }
            }
        }

        return 'Unknown Infobip error';
    }

    /**
     * Extract the error message from an Infobip request-level error response.
     *
     * @param array<string, mixed> $response
     */
    public function getRequestError(array $response): ?string
    {
        $serviceException = $response['requestError']['serviceException'] ?? null;

        if (!is_array($serviceException)) {
            return null;
        }

        foreach (['text', 'messageId', 'validationErrors'] as $key) {
            $value = $serviceException[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
