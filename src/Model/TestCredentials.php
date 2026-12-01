<?php

namespace ForumPay\PaymentGateway\Model;

use ForumPay\PaymentGateway\Exception\ForumPayException;
use ForumPay\PaymentGateway\Exception\ForumPayHttpException;
use ForumPay\PaymentGateway\Helper\Data as ForumPayConfig;
use ForumPay\PaymentGateway\Helper\UrlValidator;
use ForumPay\PaymentGateway\Api\Data\WebhookPingResponseFactoryInterface;
use ForumPay\PaymentGateway\Model\Logger\ForumPayLogger;
use ForumPay\PaymentGateway\Model\Payment\ApiKeyPermissionsEvaluator;
use ForumPay\PaymentGateway\Model\Payment\ForumPay;
use ForumPay\PaymentGateway\Model\Payment\WebhookPingEvaluator;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\ApiExceptionInterface;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\InvalidApiResponseException;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\InvalidResponseStatusCodeException;

class TestCredentials
{
    /**
     * ForumPay payment model
     *
     * @var ForumPay
     */
    private ForumPay $forumPay;

    /**
     * @var ForumPayLogger
     */
    private ForumPayLogger $logger;

    /**
     * @var ForumPayConfig
     */
    private ForumPayConfig $forumPayConfig;

    /**
     * @var ApiKeyPermissionsEvaluator
     */
    private ApiKeyPermissionsEvaluator $apiKeyPermissionsEvaluator;

    /**
     * @var WebhookPingResponseFactoryInterface
     */
    private WebhookPingResponseFactoryInterface $webhookPingResponseFactory;

    /**
     * @var WebhookPingEvaluator
     */
    private WebhookPingEvaluator $webhookPingEvaluator;

    /**
     * @var UrlValidator
     */
    private UrlValidator $urlValidator;

    /**
     * @param ForumPay $forumPay
     * @param ForumPayLogger $logger
     * @param ForumPayConfig $forumPayConfig
     * @param ApiKeyPermissionsEvaluator $apiKeyPermissionsEvaluator
     * @param WebhookPingResponseFactoryInterface $webhookPingResponseFactory
     * @param WebhookPingEvaluator $webhookPingEvaluator
     * @param UrlValidator|null $urlValidator
     */
    public function __construct(
        ForumPay $forumPay,
        ForumPayLogger $logger,
        ForumPayConfig $forumPayConfig,
        ApiKeyPermissionsEvaluator $apiKeyPermissionsEvaluator,
        WebhookPingResponseFactoryInterface $webhookPingResponseFactory,
        WebhookPingEvaluator $webhookPingEvaluator,
        ?UrlValidator $urlValidator = null
    ) {
        $this->forumPay = $forumPay;
        $this->logger = $logger;
        $this->forumPayConfig = $forumPayConfig;
        $this->apiKeyPermissionsEvaluator = $apiKeyPermissionsEvaluator;
        $this->webhookPingResponseFactory = $webhookPingResponseFactory;
        $this->webhookPingEvaluator = $webhookPingEvaluator;
        $this->urlValidator = $urlValidator ?? new UrlValidator();
    }

    /**
     * Test API credentials: Ping for connectivity, then /Me for permissions.
     *
     * @param array $request
     * @return \ForumPay\PaymentGateway\Model\Data\TestCredentials
     * @throws \Exception
     */
    public function executeWithParams(array $request): \ForumPay\PaymentGateway\Model\Data\TestCredentials
    {
        try {
            $this->logger->info('Test credentials entrypoint called.');

            $apiEnv = $request['apiEnv'] ?? '';
            $apiKey = $request['apiKey'] ?? '';
            $apiSecret = $request['apiSecret'] ?? '';
            $apiUrlOverride = trim((string) ($request['apiUrlOverride'] ?? ''));
            $webhookUrl = $request['webhookUrl'] ?? '';

            if ($apiEnv === '') {
                throw new ForumPayException(__('API environment is required.'));
            }

            if (!$this->forumPayConfig->isAllowedApiEnvironment($apiEnv)) {
                throw new ForumPayException(__('Invalid API environment.'));
            }

            if ($apiUrlOverride !== '' && ($error = $this->urlValidator->apiUrlError($apiUrlOverride)) !== null) {
                throw new ForumPayException(
                    $error,
                    null,
                    UrlValidator::INVALID_URL_ERROR_CODE
                );
            }

            $webhookUrl = trim((string) $webhookUrl);
            if ($webhookUrl !== '' && ($error = $this->urlValidator->webhookUrlError($webhookUrl)) !== null) {
                throw new ForumPayException(
                    $error,
                    null,
                    UrlValidator::INVALID_URL_ERROR_CODE
                );
            }

            $credentials = $this->forumPayConfig->resolveCredentials(
                $apiUrlOverride,
                $apiKey,
                $apiSecret,
                $apiEnv
            );

            $response = $this->forumPay->ping(
                $apiEnv,
                $credentials['apiUser'],
                $credentials['apiSecret'],
                $apiUrlOverride,
                $webhookUrl
            );

            $this->logger->debug('Ping response.', ['response' => $response->toArray()]);

            $permissions = null;
            try {
                $permissions = $this->forumPay->getMe(
                    $apiEnv,
                    $credentials['apiUser'],
                    $credentials['apiSecret'],
                    $apiUrlOverride
                )->getApiPermissions();
            } catch (ApiExceptionInterface $e) {
                $this->logger->logApiException($e);
            }
            $permissionsStatus = $this->apiKeyPermissionsEvaluator->evaluate($permissions);
            $this->logger->debug('GetMe permissions evaluated.', [
                'permissionsStatus' => $permissionsStatus,
                'permissions' => $permissions,
            ]);

            $this->logger->info('Test credentials entrypoint finished.');

            $webhookPingResult = $response->getWebhookResult();

            if ($webhookPingResult) {
                $webhookPing = $this->webhookPingResponseFactory->create($webhookPingResult);
                $webhookSuccess = $this->webhookPingEvaluator->isSuccessful(
                    $webhookPing,
                    $this->forumPay->getInstanceIdentifier()
                );

                return new \ForumPay\PaymentGateway\Model\Data\TestCredentials(
                    'OK',
                    $webhookSuccess ? 'OK' : 'FAILED',
                    $webhookPing,
                    $permissionsStatus,
                    $permissions
                );
            }

            return new \ForumPay\PaymentGateway\Model\Data\TestCredentials(
                'OK',
                null,
                null,
                $permissionsStatus,
                $permissions
            );
        } catch (ForumPayException $e) {
            $this->logger->critical($e->getMessage(), $e->getTrace());
            throw $e;
        } catch (InvalidApiResponseException $e) {
            $this->logger->logApiException($e);
            throw new ForumPayHttpException($e->getMessage(), $e->getCfRayId(), 0);
        } catch (InvalidResponseStatusCodeException $e) {
            $this->logger->logApiException($e);
            throw new ForumPayHttpException(
                $e->getMessage(),
                $e->getCfRayId(),
                $e->getResponseStatusCode()
            );
        } catch (ApiExceptionInterface $e) {
            $this->logger->logApiException($e);
            throw new ForumPayHttpException(
                $e->getMessage(),
                $e->getCfRayId(),
                $e->getCode() ?? 0
            );
        } catch (\Exception $e) {
            $this->logger->critical($e->getMessage(), $e->getTrace());
            throw new \Exception($e->getMessage(), 500, $e);
        }
    }
}
