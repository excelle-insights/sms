<?php

declare(strict_types=1);

namespace ExcelleInsights\Sms\Providers\Infobip;

use ExcelleInsights\Sms\Contracts\HttpClientInterface;
use ExcelleInsights\Sms\Contracts\SmsProviderInterface;
use ExcelleInsights\Sms\Entities\Balance;
use ExcelleInsights\Sms\Entities\DeliveryReport;
use ExcelleInsights\Sms\Entities\InboundMessage;
use ExcelleInsights\Sms\Entities\MessageStatus;
use ExcelleInsights\Sms\Entities\ProviderCapabilities;
use ExcelleInsights\Sms\Entities\SendRequest;
use ExcelleInsights\Sms\Entities\SendResult;

class InfobipProvider implements SmsProviderInterface
{
    public const KEY = 'infobip';

    /**
     * @param callable $configResolver fn(?int $tenantId): InfobipConfig
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly InfobipResponseMapper $mapper,
        private $configResolver,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getDisplayName(): string
    {
        return 'Infobip';
    }

    public function capabilities(): ProviderCapabilities
    {
        return new ProviderCapabilities(
            bulk: true,
            inbound: false,
            balance: false,
            deliveryReportWebhook: false,
            deliveryReportPolling: false,
        );
    }

    public function send(SendRequest $request): SendResult
    {
        $config = $this->resolveConfig($request->tenantId);

        $senderId = $request->senderId ?? $config->senderId;
        $applicationId = $this->stringOption($request->options, 'application_id') ?? $config->applicationId;
        $entityId = $this->stringOption($request->options, 'entity_id') ?? $config->entityId;

        $message = [
            'destinations' => [
                ['to' => $request->to],
            ],
        ];

        if ($config->usesAdvancedTextApi()) {
            $message['text'] = $request->body;

            if ($senderId !== null && $senderId !== '') {
                $message['from'] = $senderId;
            }
        } else {
            $message['content'] = [
                'text' => $request->body,
            ];

            if ($senderId !== null && $senderId !== '') {
                $message['sender'] = $senderId;
            }
        }

        if ($applicationId !== null && $applicationId !== '') {
            $message['applicationId'] = $applicationId;
        }

        if ($entityId !== null && $entityId !== '') {
            $message['entityId'] = $entityId;
        }

        $response = $this->httpClient->post($config->endpoint() . $config->messagesPath(), [
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Authorization' => 'App ' . $config->apiKey,
            ],
            'body' => (string) json_encode([
                'messages' => [$message],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        $data = $this->decodeResponse($response->body);

        if (!$response->isSuccessful()) {
            $error = $this->mapper->getRequestError($data) ?? $response->body;

            throw new \RuntimeException("Infobip send failed: {$error}");
        }

        $messages = $this->mapper->extractMessages($data);
        $messageResult = $messages[0] ?? null;

        if ($messageResult === null) {
            throw new \RuntimeException('Infobip response missing message data');
        }

        if ($this->mapper->isAccepted($messageResult)) {
            return new SendResult(
                status: MessageStatus::SENT,
                providerMessageId: $this->mapper->getMessageId($messageResult),
            );
        }

        $error = $this->mapper->getMessageError($messageResult);

        if ($this->mapper->isPermanentError($messageResult)) {
            throw new \RuntimeException("Infobip permanent error: {$error}");
        }

        return new SendResult(
            status: MessageStatus::FAILED,
            error: $error,
        );
    }

    /**
     * @param array<int, SendRequest> $requests
     *
     * @return array<int, SendResult>
     */
    public function sendBulk(array $requests): array
    {
        $results = [];

        foreach ($requests as $request) {
            $results[] = $this->send($request);
        }

        return $results;
    }

    public function getStatus(string $providerMessageId): ?DeliveryReport
    {
        return null;
    }

    public function parseDeliveryReport(array $headers, string $payload): ?DeliveryReport
    {
        return null;
    }

    public function parseInbound(array $headers, string $payload): ?InboundMessage
    {
        return null;
    }

    public function getBalance(): ?Balance
    {
        return null;
    }

    private function resolveConfig(?int $tenantId): InfobipConfig
    {
        $config = ($this->configResolver)($tenantId);

        if (!$config instanceof InfobipConfig) {
            throw new \RuntimeException('Infobip config resolver did not return a valid config');
        }

        if ($config->apiKey === '') {
            throw new \RuntimeException('Infobip credentials are not configured');
        }

        return $config;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function stringOption(array $options, string $key): ?string
    {
        $value = $options[$key] ?? null;

        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(string $body): array
    {
        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }
}
