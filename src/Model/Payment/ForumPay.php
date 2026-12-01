<?php

namespace ForumPay\PaymentGateway\Model\Payment;

use ForumPay\PaymentGateway\Exception\ForumPayException;
use ForumPay\PaymentGateway\Exception\QuoteIsNotActiveException;
use ForumPay\PaymentGateway\Exception\TransactionDetailsMissingException;
use ForumPay\PaymentGateway\Model\Data\Payer\Payer;
use ForumPay\PaymentGateway\Model\Logger\ForumPayLogger;
use ForumPay\PaymentGateway\PHPClient\Http\Exception\ApiExceptionInterface;
use ForumPay\PaymentGateway\PHPClient\Response\MeResponse;
use ForumPay\PaymentGateway\PHPClient\Response\PingResponse;
use ForumPay\PaymentGateway\PHPClient\Response\RequestKycResponse;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;
use Magento\Payment\Helper\Data as PaymentData;
use Magento\Payment\Model\Method\Logger;
use Magento\Quote\Model\Quote;
use ForumPay\PaymentGateway\PHPClient\PaymentGatewayApi;
use ForumPay\PaymentGateway\PHPClient\PaymentGatewayApiInterface;
use ForumPay\PaymentGateway\PHPClient\Response\CheckPaymentResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetCurrencyListResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetRateResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetRatesResponse;
use ForumPay\PaymentGateway\PHPClient\Response\GetWalletAppsResponse;
use ForumPay\PaymentGateway\Helper\Data;
use ForumPay\PaymentGateway\Helper\UrlValidator;
use ForumPay\PaymentGateway\PHPClient\Response\StartPaymentResponse;

/**
 * ForumPay payment method model
 */
class ForumPay extends \Magento\Payment\Model\Method\AbstractMethod
{
    public const PAYMENT_METHOD_CODE = 'forumpay';

    private const PAYER_IP_CONFIG_HINT = 'Starting payment without payer_ip. ForumPay rejects the payment if the '
        . 'account requires the payer IP. If the store is behind a proxy or load balancer, configure '
        . 'alternativeHeaders/trustedProxies of Magento\Framework\HTTP\PhpEnvironment\RemoteAddress in di.xml.';

    /**
     * @var string
     */
    protected $_code = self::PAYMENT_METHOD_CODE;

    /**
     * @var bool
     */
    protected $_isOffline = false;

    /**
     * @var bool
     */
    protected $_isGateway = true;

    /**
     * @var PaymentGatewayApiInterface|null
     */
    private ?PaymentGatewayApiInterface $apiClient = null;

    /**
     * @var Data
     */
    private Data $forumPayConfig;

    /**
     * @var OrderManager
     */
    private OrderManager $orderManager;

    /**
     * @var \Psr\Log\LoggerInterface
     */
    private \Psr\Log\LoggerInterface $psrLogger;

    /**
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    private \Magento\Framework\App\ProductMetadataInterface $productMetadata;

    /**
     * @var UrlValidator
     */
    private UrlValidator $urlValidator;

    /**
     * @var RemoteAddress
     */
    private RemoteAddress $remoteAddress;

    /**
     * ForumPay payment method constructor
     *
     * @param Context $context
     * @param Registry $registry
     * @param ExtensionAttributesFactory $extensionFactory
     * @param AttributeValueFactory $customAttributeFactory
     * @param PaymentData $paymentData
     * @param ScopeConfigInterface $scopeConfig
     * @param Logger $logger
     * @param Data $forumPayConfig
     * @param OrderManager $orderManager
     * @param \Magento\Framework\App\ProductMetadataInterface $productMetadata
     * @param ForumPayLogger $forumPayLogger
     * @param UrlValidator $urlValidator
     * @param RemoteAddress $remoteAddress
     */
    public function __construct(
        Context                    $context,
        Registry                   $registry,
        ExtensionAttributesFactory $extensionFactory,
        AttributeValueFactory      $customAttributeFactory,
        PaymentData                $paymentData,
        ScopeConfigInterface       $scopeConfig,
        Logger                     $logger,
        Data                       $forumPayConfig,
        OrderManager               $orderManager,
        \Magento\Framework\App\ProductMetadataInterface $productMetadata,
        ForumPayLogger $forumPayLogger,
        UrlValidator $urlValidator,
        RemoteAddress $remoteAddress
    ) {
        $this->forumPayConfig = $forumPayConfig;
        $this->orderManager = $orderManager;
        $this->psrLogger = $forumPayLogger;
        $this->productMetadata = $productMetadata;
        $this->urlValidator = $urlValidator;
        $this->remoteAddress = $remoteAddress;

        parent::__construct(
            $context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $logger
        );
    }

    /**
     * Get instance identifier
     *
     * @return string
     */
    public function getInstanceIdentifier(): string
    {
        return sprintf(
            '%s-%s-%s-%s-%s',
            'forumpay-magento',
            $this->forumPayConfig->getVersion(),
            $this->productMetadata->getName(),
            $this->productMetadata->getEdition(),
            $this->productMetadata->getVersion(),
        );
    }

    /**
     * Ping api to check configuration
     *
     * @param string $apiEnv
     * @param string $apiKey
     * @param string $apiSecret
     * @param string $apiUrlOverride
     * @param string $webhookUrl
     * @return PingResponse
     */
    public function ping(
        string $apiEnv,
        string $apiKey,
        string $apiSecret,
        string $apiUrlOverride,
        string $webhookUrl
    ): PingResponse {
        $override = trim($apiUrlOverride);
        $apiUrl = $override !== '' ? $override : $apiEnv;

        return $this->initApiClient(
            $apiUrl,
            $apiKey,
            $apiSecret,
        )->ping($webhookUrl);
    }

    /**
     * Fetch the authenticated API key profile, including permissions.
     *
     * @param string $apiEnv
     * @param string $apiKey
     * @param string $apiSecret
     * @param string $apiUrlOverride
     * @return MeResponse
     */
    public function getMe(
        string $apiEnv,
        string $apiKey,
        string $apiSecret,
        string $apiUrlOverride
    ): MeResponse {
        $override = trim($apiUrlOverride);
        $apiUrl = $override !== '' ? $override : $apiEnv;

        return $this->initApiClient(
            $apiUrl,
            $apiKey,
            $apiSecret,
        )->getMe();
    }

    /**
     * This method initiates a KYC request by sending an email to request a KYC via an API call.
     *
     * @return RequestKycResponse
     * @throws ApiExceptionInterface
     * @throws ForumPayException
     */
    public function requestKyc(): RequestKycResponse
    {
        return $this->getApiClient()->requestKyc($this->orderManager->getOrderCustomerEmail());
    }

    /**
     * Get list of available cryptocurrencies from ForumPay for current active quote FIAT currency
     *
     * @return GetCurrencyListResponse
     * @throws ForumPayException
     */
    public function getCryptoCurrencyList(): GetCurrencyListResponse
    {
        $quote = $this->getCurrentQuote();
        $currency = $quote->getQuoteCurrencyCode();

        if (empty($currency)) {
            throw new ForumPayException(
                __('Store currency could not be determined')
            );
        }

        return $this->getApiClient()->getCurrencyList($currency);
    }

    /**
     * Get current rate information from ForumPay
     *
     * @param string $currency
     * @return GetRateResponse
     * @throws ForumPayException
     */
    public function getRate(string $currency): GetRateResponse
    {
        try {
            $quote = $this->getCurrentQuote();
            if (!$quote->getIsActive()) {
                throw new QuoteIsNotActiveException(__("Quote is not active. Order is already created."));
            }
        } catch (ForumPayException $e) {
            throw new QuoteIsNotActiveException(__("Quote is not active. Order is already created."));
        }

        return $this->getApiClient()->getRate(
            $this->forumPayConfig->getPosId(),
            $quote->getQuoteCurrencyCode(),
            number_format($quote->getGrandTotal(), 2, '.', ''),
            $currency,
            $this->forumPayConfig->isAcceptZeroConfirmations() ? 'true' : 'false',
            null,
            null,
            null
        );
    }

    /**
     * Get rates for multiple cryptocurrencies from ForumPay
     *
     * @param string $currencies Comma-separated list of cryptocurrency codes (e.g., "BTC,ETH,USDT")
     * @return GetRatesResponse
     * @throws ForumPayException
     */
    public function getRates(string $currencies): GetRatesResponse
    {
        try {
            $quote = $this->getCurrentQuote();
            if (!$quote->getIsActive()) {
                throw new QuoteIsNotActiveException(__("Quote is not active. Order is already created."));
            }
        } catch (ForumPayException $e) {
            throw new QuoteIsNotActiveException(__("Quote is not active. Order is already created."));
        }

        return $this->getApiClient()->getRates(
            $this->forumPayConfig->getPosId(),
            $quote->getQuoteCurrencyCode(),
            number_format($quote->getGrandTotal(), 2, '.', ''),
            $currencies,
            $this->forumPayConfig->isAcceptZeroConfirmations() ? 'true' : 'false',
            null,
            null,
            null,
            null
        );
    }

    /**
     * Start payment for the current order.
     *
     * @param string $currency
     * @param string $paymentId
     * @param string|null $kycPin
     * @param Payer|null $payer
     * @return StartPaymentResponse
     * @throws ForumPayException
     * @throws \Magento\Framework\Exception\AlreadyExistsException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function startPayment(
        string $currency,
        string $paymentId,
        ?string $kycPin,
        ?Payer $payer
    ): StartPaymentResponse {
        $order = $this->orderManager->getCurrentOrder();
        $this->orderManager->updateOrderStatus(
            $order,
            $this->forumPayConfig->getNewOrderStatus()
        );

        $response = $this->getApiClient()->startPayment(
            $this->forumPayConfig->getPosId(),
            $order->getOrderCurrencyCode(),
            $paymentId,
            $this->orderManager->getBaseGrandTotal(),
            $currency,
            $order->getIncrementId(),
            $this->forumPayConfig->isAcceptZeroConfirmations() ? 'true' : 'false',
            $this->getOrderRemoteIp(),
            $order->getCustomerEmail(),
            $order->getCustomerIsGuest()
                ? 'guest-order-id_' . $order->getId() . '_' . $this->forumPayConfig->getInstallationId()
                : 'user-id_' . $order->getCustomerId() . '_' . $this->forumPayConfig->getInstallationId(),
            $this->forumPayConfig->getAcceptUnderpayment() ? 'true' : 'false',
            $this->calculateMinimumOrderValue(
                $this->forumPayConfig->getAcceptUnderpayment(),
                $this->forumPayConfig->getAcceptUnderpaymentThreshold()
            ),
            $this->forumPayConfig->getAcceptOverpayment() ? 'true' : 'false',
            null,
            null,
            null,
            null,
            null,
            $kycPin,
            $this->forumPayConfig->getAcceptLatePayment() ? 'true' : 'false',
            $this->forumPayConfig->getWebhookUrl(),
            null,
            null,
            $this->calculateMaximumOrderValue(
                $this->forumPayConfig->getAcceptOverpayment(),
                $this->forumPayConfig->getAcceptOverpaymentThreshold()
            ),
            $payer ? $payer->toArray() : null,
            $this->forumPayConfig->getNetworkProcessingFeePaidBy(),
        );

        $this->orderManager->savePaymentDataToOrder(
            $order,
            $response,
            $paymentId,
            $this->forumPayConfig->getOrderStatusAfterPayment()
        );

        return $response;
    }

    /**
     * Get detailed payment information for ForumPay
     *
     * @param string $paymentId
     * @return CheckPaymentResponse
     * @throws ForumPayException
     */
    public function checkPayment(string $paymentId): CheckPaymentResponse
    {
        $transactionDetails = $this->orderManager->getTransactionAdditionalInformation($paymentId);

        if (!array_key_exists('address', $transactionDetails)) {
            throw new TransactionDetailsMissingException(
                __("Transaction not found by transaction ID. Order already processed.")
            );
        }

        $response = $this->getApiClient()->checkPayment(
            $this->forumPayConfig->getPosId(),
            $transactionDetails['currency'],
            $paymentId,
            $transactionDetails['address']
        );

        if (strtolower($response->getStatus()) == 'confirmed') {
            $this->orderManager->savePaymentDataToOrder(
                $this->orderManager->getOrderByPaymentId($paymentId),
                $response,
                $paymentId,
                $this->forumPayConfig->getOrderStatusAfterPayment(),
                $this->forumPayConfig->getAcceptLatePayment(),
                ($this->forumPayConfig->getAcceptUnderpayment() && $this->forumPayConfig->getAcceptUnderpaymentModifyOrderTotal())
                    ? $this->forumPayConfig->getAcceptUnderpaymentModifyOrderTotalDescription()
                    : '',
                ($this->forumPayConfig->getAcceptOverpayment() && $this->forumPayConfig->getAcceptOverpaymentModifyOrderTotal())
                    ? $this->forumPayConfig->getAcceptOverpaymentModifyOrderTotalDescription()
                    : '',
            );
        }

        if (strtolower($response->getStatus()) == 'cancelled') {
            $this->orderManager->savePaymentDataToOrder(
                $this->orderManager->getOrderByPaymentId($paymentId),
                $response,
                $paymentId,
                $this->forumPayConfig->getOrderStatusAfterPayment(),
                $this->forumPayConfig->getAcceptLatePayment(),
            );
            $this->orderManager->restoreCart();
        }

        return $response;
    }

    /**
     * Cancel the payment on ForumPay
     *
     * @param string $paymentId
     * @param string $reason
     * @param string $description
     */
    public function cancelPayment(string $paymentId, string $reason = '', string $description = '')
    {
        $transactionDetails = $this->orderManager->getTransactionAdditionalInformation($paymentId);

        $response = $this->getApiClient()->cancelPayment(
            $this->forumPayConfig->getPosId(),
            $transactionDetails['currency'],
            $paymentId,
            $transactionDetails['address'],
            $reason,
            $description,
        );

        if ($response->isCancelled() && strtolower($response->getStatus()) == 'cancelled') {
            $this->orderManager->restoreCart();
        }
    }

    /**
     * Returns last order items in shopping cart
     *
     * @return void
     */
    public function restoreCart(): void
    {
        $this->orderManager->restoreCart();
    }

    /**
     * Get list of available wallet apps from ForumPay
     *
     * @return GetWalletAppsResponse
     */
    public function getWalletApps(): GetWalletAppsResponse
    {
        return $this->getApiClient()->getWalletApps();
    }

    /**
     * Get current quote
     *
     * @return Quote
     * @throws ForumPayException
     */
    private function getCurrentQuote(): Quote
    {
        $quote = $this->orderManager->getQuote();

        if (!$quote || $quote->getId() === null) {
            throw new ForumPayException(
                __('ForumPay payment method must be used after the Quote is generated.')
            );
        }

        if ((int) $quote->getItemsCount() <= 0) {
            throw new ForumPayException(
                __('ForumPay payment method must be used after the Quote is generated.')
            );
        }

        return $quote;
    }

    /**
     * Resolve the payer IP with Magento's trusted remote address, or null to start the payment without it.
     *
     * @return string|null
     */
    private function getOrderRemoteIp(): ?string
    {
        $remoteAddress = $this->remoteAddress->getRemoteAddress();
        if (!$remoteAddress) {
            $this->psrLogger->warning(
                'Can not get payer_ip with getRemoteAddress(). ' . self::PAYER_IP_CONFIG_HINT
            );
            return null;
        }

        if (!$this->isPublicIp($remoteAddress)) {
            $this->psrLogger->warning(
                'getRemoteAddress() returns a private or reserved IP address instead of the public address of the payer. '
                . self::PAYER_IP_CONFIG_HINT,
                ['remote_address' => $remoteAddress]
            );
            return null;
        }

        return $remoteAddress;
    }

    /**
     * Check whether an IP is valid and not private or reserved.
     *
     * @param string $ip
     * @return bool
     */
    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * Calculate Minimum Order Value
     *
     * @param bool $acceptUnderpayment
     * @param int|string $acceptUnderpaymentThreshold
     *
     * @return float|string
     *
     * @throws ForumPayException
     */
    private function calculateMinimumOrderValue(bool $acceptUnderpayment, $acceptUnderpaymentThreshold)
    {
        if (!$acceptUnderpayment || $acceptUnderpaymentThreshold === '') {
            return '';
        }

        $total = $this->orderManager->getBaseGrandTotal();
        $percentage = floatval($acceptUnderpaymentThreshold);
        $minimumOrderValue = (1 - $percentage / 100) * $total;

        return round($minimumOrderValue, 2);
    }

    /**
     * Calculate Maximum Order Value
     *
     * @param bool $acceptOverpayment
     * @param int|string $acceptOverpaymentThreshold
     *
     * @return float|string
     *
     * @throws ForumPayException
     */
    private function calculateMaximumOrderValue(bool $acceptOverpayment, $acceptOverpaymentThreshold)
    {
        if (!$acceptOverpayment || $acceptOverpaymentThreshold === '') {
            return '';
        }

        $total = $this->orderManager->getBaseGrandTotal();
        $percentage = floatval($acceptOverpaymentThreshold);
        $maximumOrderValue = (1 + $percentage / 100) * $total;

        return round($maximumOrderValue, 2);
    }

    /**
     * Create the API client from the saved settings on first use, so a saved custom environment URL that
     * is no longer allowed (e.g. http:// saved before HTTPS was required) fails the request with a clear
     * error instead of a fatal error on every plugin request.
     *
     * @return PaymentGatewayApiInterface
     * @throws ForumPayException
     */
    private function getApiClient(): PaymentGatewayApiInterface
    {
        if ($this->apiClient !== null) {
            return $this->apiClient;
        }

        $apiUrlOverride = trim((string) $this->forumPayConfig->getApiUrlOverride());
        if ($apiUrlOverride !== '' && ($error = $this->urlValidator->apiUrlError($apiUrlOverride)) !== null) {
            throw new ForumPayException(
                $error,
                null,
                UrlValidator::INVALID_URL_ERROR_CODE
            );
        }

        $this->apiClient = $this->initApiClient(
            trim((string) $this->forumPayConfig->getApiUrl()),
            (string) $this->forumPayConfig->getMerchantApiUser(),
            (string) $this->forumPayConfig->getMerchantApiSecret()
        );

        return $this->apiClient;
    }

    /**
     * Initialize Api Client
     *
     * @param string $apiUrl
     * @param string $apiUser
     * @param string $apiSecret
     *
     * @return PaymentGatewayApiInterface
     */
    private function initApiClient(string $apiUrl, string $apiUser, string $apiSecret): PaymentGatewayApiInterface
    {
        return new PaymentGatewayApi(
            $apiUrl,
            $apiUser,
            $apiSecret,
            sprintf(
                "fp-pgw[%s] %s %s %s on PHP %s",
                $this->forumPayConfig->getVersion(),
                $this->productMetadata->getName(),
                $this->productMetadata->getEdition(),
                $this->productMetadata->getVersion(),
                phpversion()
            ),
            $this->forumPayConfig->getStoreLocale(),
            null,
            $this->psrLogger
        );
    }
}
