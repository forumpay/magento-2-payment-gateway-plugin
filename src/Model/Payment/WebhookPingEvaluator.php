<?php

namespace ForumPay\PaymentGateway\Model\Payment;

use ForumPay\PaymentGateway\Api\Data\WebhookPingResponseInterface;

/**
 * Evaluates webhook ping results from the ForumPay ping API.
 */
class WebhookPingEvaluator
{
    /**
     * Whether the webhook ping succeeded for this Magento instance.
     *
     * @param WebhookPingResponseInterface $webhookPing
     * @param string $instanceIdentifier
     * @return bool
     */
    public function isSuccessful(WebhookPingResponseInterface $webhookPing, string $instanceIdentifier): bool
    {
        return $webhookPing->getStatus() === 'ok'
            && hash('sha256', $instanceIdentifier) === $webhookPing->getResponseBody();
    }
}
