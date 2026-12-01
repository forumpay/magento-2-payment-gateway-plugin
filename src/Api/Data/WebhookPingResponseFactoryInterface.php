<?php

namespace ForumPay\PaymentGateway\Api\Data;

/**
 * Dto for webhook ping response factory
 */
interface WebhookPingResponseFactoryInterface
{
    /**
     * Create an instance of the webhook ping response DTO from ping API webhook_result payload.
     *
     * @param array $webhookPingResult
     * @return WebhookPingResponseInterface
     */
    public function create(array $webhookPingResult): WebhookPingResponseInterface;
}
