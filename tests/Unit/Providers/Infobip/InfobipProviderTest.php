<?php

declare(strict_types=1);

namespace ExcelleInsights\Sms\Tests\Unit\Providers\Infobip;

use ExcelleInsights\Sms\Contracts\HttpResponse;
use ExcelleInsights\Sms\Entities\MessageStatus;
use ExcelleInsights\Sms\Entities\SendRequest;
use ExcelleInsights\Sms\Providers\Infobip\InfobipConfig;
use ExcelleInsights\Sms\Providers\Infobip\InfobipProvider;
use ExcelleInsights\Sms\Providers\Infobip\InfobipResponseMapper;
use ExcelleInsights\Sms\Tests\Mocks\MockHttpClient;
use PHPUnit\Framework\TestCase;

final class InfobipProviderTest extends TestCase
{
    private MockHttpClient $httpClient;
    private InfobipProvider $provider;

    protected function setUp(): void
    {
        $this->httpClient = new MockHttpClient();

        $this->provider = new InfobipProvider(
            $this->httpClient,
            new InfobipResponseMapper(),
            fn (): InfobipConfig => new InfobipConfig(
                apiKey: 'test_key',
                senderId: 'TEST_SENDER',
                baseUrl: 'https://abc.api.infobip.com/',
            ),
        );
    }

    public function testSendReturnsSentResult(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'bulkId' => 'bulk_1',
            'messages' => [
                [
                    'messageId' => 'msg_1',
                    'status' => [
                        'groupId' => 1,
                        'groupName' => 'PENDING',
                        'id' => 26,
                        'name' => 'PENDING_ACCEPTED',
                        'description' => 'Message accepted for delivery',
                    ],
                    'destination' => '+254712345678',
                ],
            ],
        ])));

        $result = $this->provider->send(new SendRequest(
            to: '+254712345678',
            body: 'Hello from Infobip',
        ));

        self::assertTrue($result->isSuccess());
        self::assertSame(MessageStatus::SENT, $result->status);
        self::assertSame('msg_1', $result->providerMessageId);

        $request = $this->httpClient->requests[0];
        self::assertSame('https://abc.api.infobip.com/sms/3/messages', $request['url']);
        self::assertSame('App test_key', $request['options']['headers']['Authorization']);
        self::assertSame('application/json', $request['options']['headers']['Content-Type']);

        $body = json_decode((string) $request['options']['body'], true);
        self::assertIsArray($body);
        self::assertSame('TEST_SENDER', $body['messages'][0]['sender']);
        self::assertSame('+254712345678', $body['messages'][0]['destinations'][0]['to']);
        self::assertSame('Hello from Infobip', $body['messages'][0]['content']['text']);
        self::assertArrayNotHasKey('applicationId', $body['messages'][0]);
        self::assertArrayNotHasKey('entityId', $body['messages'][0]);
    }

    public function testSendIncludesConfiguredApplicationAndEntityIds(): void
    {
        $provider = new InfobipProvider(
            $this->httpClient,
            new InfobipResponseMapper(),
            fn (): InfobipConfig => new InfobipConfig(
                apiKey: 'test_key',
                senderId: 'TEST_SENDER',
                applicationId: 'default',
                entityId: 'PROPERTIES',
            ),
        );

        $this->httpClient->queueResponse($this->successfulResponse());

        $provider->send(new SendRequest(to: '+254712345678', body: 'Token 13524'));

        $body = json_decode((string) $this->httpClient->requests[0]['options']['body'], true);
        self::assertIsArray($body);
        self::assertSame('default', $body['messages'][0]['applicationId']);
        self::assertSame('PROPERTIES', $body['messages'][0]['entityId']);
    }

    public function testSendOptionsOverrideApplicationAndEntityIds(): void
    {
        $provider = new InfobipProvider(
            $this->httpClient,
            new InfobipResponseMapper(),
            fn (): InfobipConfig => new InfobipConfig(
                apiKey: 'test_key',
                applicationId: 'default',
                entityId: 'PROPERTIES',
            ),
        );

        $this->httpClient->queueResponse($this->successfulResponse());

        $provider->send(new SendRequest(
            to: '+254712345678',
            body: 'Token 13524',
            options: [
                'application_id' => 'override',
                'entity_id' => 'OVERRIDE',
            ],
        ));

        $body = json_decode((string) $this->httpClient->requests[0]['options']['body'], true);
        self::assertIsArray($body);
        self::assertSame('override', $body['messages'][0]['applicationId']);
        self::assertSame('OVERRIDE', $body['messages'][0]['entityId']);
    }

    public function testSendUsesAdvancedTextApiWhenConfigured(): void
    {
        $provider = new InfobipProvider(
            $this->httpClient,
            new InfobipResponseMapper(),
            fn (): InfobipConfig => new InfobipConfig(
                apiKey: 'test_key',
                senderId: 'HFCB',
                baseUrl: 'https://dn8rr.api.infobip.com',
                applicationId: 'default',
                entityId: 'PROPERTIES',
                apiPath: '/sms/2/text/advanced',
            ),
        );

        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                ['messageId' => 'msg_1', 'status' => ['groupName' => 'PENDING']],
            ],
        ])));

        $result = $provider->send(new SendRequest(to: '+254712388882', body: 'Token 13524'));

        self::assertTrue($result->isSuccess());

        $request = $this->httpClient->requests[0];
        self::assertSame('https://dn8rr.api.infobip.com/sms/2/text/advanced', $request['url']);

        $body = json_decode((string) $request['options']['body'], true);
        self::assertIsArray($body);
        self::assertSame('HFCB', $body['messages'][0]['from']);
        self::assertSame('Token 13524', $body['messages'][0]['text']);
        self::assertSame('default', $body['messages'][0]['applicationId']);
        self::assertSame('PROPERTIES', $body['messages'][0]['entityId']);
        self::assertArrayNotHasKey('sender', $body['messages'][0]);
        self::assertArrayNotHasKey('content', $body['messages'][0]);
    }

    public function testSendUsesRequestSenderId(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                ['messageId' => 'msg_1', 'status' => ['groupName' => 'ACCEPTED']],
            ],
        ])));

        $this->provider->send(new SendRequest(
            to: '+254712345678',
            body: 'Hello',
            senderId: 'CUSTOM',
        ));

        $body = json_decode((string) $this->httpClient->requests[0]['options']['body'], true);
        self::assertIsArray($body);
        self::assertSame('CUSTOM', $body['messages'][0]['sender']);
    }

    public function testSendOmitsSenderWhenNotConfigured(): void
    {
        $provider = new InfobipProvider(
            $this->httpClient,
            new InfobipResponseMapper(),
            fn (): InfobipConfig => new InfobipConfig(apiKey: 'test_key'),
        );

        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                ['messageId' => 'msg_1', 'status' => ['groupName' => 'DELIVERED']],
            ],
        ])));

        $result = $provider->send(new SendRequest(to: '+254712345678', body: 'Hello'));

        self::assertTrue($result->isSuccess());
        $body = json_decode((string) $this->httpClient->requests[0]['options']['body'], true);
        self::assertIsArray($body);
        self::assertArrayNotHasKey('sender', $body['messages'][0]);
    }

    public function testSendThrowsWhenCredentialsAreMissing(): void
    {
        $provider = new InfobipProvider(
            $this->httpClient,
            new InfobipResponseMapper(),
            fn (): InfobipConfig => new InfobipConfig(apiKey: ''),
        );

        try {
            $provider->send(new SendRequest(to: '+254712345678', body: 'Hello'));
            self::fail('Expected a runtime exception');
        } catch (\RuntimeException $e) {
            self::assertSame('Infobip credentials are not configured', $e->getMessage());
        }

        self::assertCount(0, $this->httpClient->requests);
    }

    public function testSendThrowsOnPermanentError(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                [
                    'messageId' => 'msg_1',
                    'status' => [
                        'groupName' => 'REJECTED',
                        'name' => 'REJECTED_DESTINATION',
                        'description' => 'Invalid destination',
                    ],
                    'error' => [
                        'groupName' => 'REJECTED',
                        'name' => 'REJECTED_DESTINATION',
                        'description' => 'Invalid destination',
                        'permanent' => true,
                    ],
                ],
            ],
        ])));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Infobip permanent error: Invalid destination');

        $this->provider->send(new SendRequest(to: '+254712345678', body: 'Hello'));
    }

    public function testSendReturnsFailedOnTransientError(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                [
                    'messageId' => 'msg_1',
                    'status' => [
                        'groupName' => 'UNDELIVERABLE',
                        'name' => 'UNDELIVERABLE_NOT_DELIVERED',
                        'description' => 'Handset unreachable',
                    ],
                    'error' => [
                        'groupName' => 'UNDELIVERABLE',
                        'name' => 'EC_ABSENT_SUBSCRIBER',
                        'description' => 'Handset unreachable',
                        'permanent' => false,
                    ],
                ],
            ],
        ])));

        $result = $this->provider->send(new SendRequest(to: '+254712345678', body: 'Hello'));

        self::assertFalse($result->isSuccess());
        self::assertSame(MessageStatus::FAILED, $result->status);
        self::assertSame('Handset unreachable', $result->error);
    }

    public function testSendThrowsOnHttpError(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(401, $this->json([
            'requestError' => [
                'serviceException' => [
                    'messageId' => 'UNAUTHORIZED',
                    'text' => 'Invalid API key',
                ],
            ],
        ])));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Infobip send failed: Invalid API key');

        $this->provider->send(new SendRequest(to: '+254712345678', body: 'Hello'));
    }

    public function testSendThrowsWhenResponseHasNoMessages(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json(['bulkId' => 'bulk_1'])));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Infobip response missing message data');

        $this->provider->send(new SendRequest(to: '+254712345678', body: 'Hello'));
    }

    public function testSendBulkSendsEachMessage(): void
    {
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                ['messageId' => 'msg_1', 'status' => ['groupName' => 'PENDING']],
            ],
        ])));
        $this->httpClient->queueResponse(new HttpResponse(200, $this->json([
            'messages' => [
                ['messageId' => 'msg_2', 'status' => ['groupName' => 'PENDING']],
            ],
        ])));

        $results = $this->provider->sendBulk([
            new SendRequest(to: '+254712345678', body: 'Hello'),
            new SendRequest(to: '+254723456789', body: 'Hello'),
        ]);

        self::assertCount(2, $results);
        self::assertSame('msg_1', $results[0]->providerMessageId);
        self::assertSame('msg_2', $results[1]->providerMessageId);
        self::assertCount(2, $this->httpClient->requests);
    }

    private function successfulResponse(): HttpResponse
    {
        return new HttpResponse(200, $this->json([
            'messages' => [
                ['messageId' => 'msg_1', 'status' => ['groupName' => 'PENDING']],
            ],
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data): string
    {
        $json = json_encode($data);
        self::assertNotFalse($json);

        return $json;
    }
}
