<?php

namespace ForumPay\PaymentGateway\Model\Data;

class TestCredentials
{
    /**
     * Response message
     *
     * @var string
     */
    private string $message;

    /**
     * Response webhook success
     *
     * @var string|null
     */
    private ?string $webhookSuccess;

    /**
     * Response webhook ping response
     *
     * @var WebhookPingResponse|null
     */
    private ?WebhookPingResponse $webhookPingResponse;

    /**
     * Evaluated API key permissions status
     *
     * @var string|null
     */
    private ?string $permissionsStatus;

    /**
     * Raw enabled capability names from the /me API response
     *
     * @var array|null
     */
    private ?array $permissions;

    /**
     * @param string $message
     * @param string|null $webhookSuccess
     * @param WebhookPingResponse|null $webhookPingResponse
     * @param string|null $permissionsStatus
     * @param array|null $permissions
     */
    public function __construct(
        string $message,
        ?string $webhookSuccess = null,
        ?WebhookPingResponse $webhookPingResponse = null,
        ?string $permissionsStatus = null,
        ?array $permissions = null
    ) {
        $this->message = $message;
        $this->webhookSuccess = $webhookSuccess;
        $this->webhookPingResponse = $webhookPingResponse;
        $this->permissionsStatus = $permissionsStatus;
        $this->permissions = $permissions;
    }

    /**
     * Return message
     *
     * @return string
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * Return webhook success
     *
     * @return string|null
     */
    public function getWebhookSuccess(): ?string
    {
        return $this->webhookSuccess;
    }

    /**
     * Return webhook ping response
     *
     * @return WebhookPingResponse|null
     */
    public function getWebhookPingResponse(): ?WebhookPingResponse
    {
        return $this->webhookPingResponse;
    }

    /**
     * Return evaluated permissions status
     *
     * @return string|null
     */
    public function getPermissionsStatus(): ?string
    {
        return $this->permissionsStatus;
    }

    /**
     * Return enabled permissions
     *
     * @return array|null
     */
    public function getPermissions(): ?array
    {
        return $this->permissions;
    }
}
