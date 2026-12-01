<?php

namespace ForumPay\PaymentGateway\Model\Data;

use ForumPay\PaymentGateway\Api\Data\WebhookPingResponseFactoryInterface;
use ForumPay\PaymentGateway\Api\Data\WebhookPingResponseInterface;

/**
 * @inheritdoc
 */
class WebhookPingResponseFactory implements WebhookPingResponseFactoryInterface
{
    /**
     * @inheritdoc
     */
    public function create(array $webhookPingResult): WebhookPingResponseInterface
    {
        $responseBody = $webhookPingResult['response_body'] ?? null;

        if (is_string($responseBody) && $responseBody !== '') {
            $decoded = json_decode($responseBody);

            if (is_object($decoded) && isset($decoded->message) && is_string($decoded->message)) {
                $responseBody = $decoded->message;
            }
        }

        return new WebhookPingResponse(
            $webhookPingResult['status'] ?? 'unknown',
            $webhookPingResult['duration'] ?? 0,
            $webhookPingResult['webhook_url'] ?? '',
            $webhookPingResult['response_code'] ?? null,
            $responseBody,
        );
    }
}
