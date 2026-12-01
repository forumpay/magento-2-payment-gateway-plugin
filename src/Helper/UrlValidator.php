<?php

namespace ForumPay\PaymentGateway\Helper;

use Laminas\Uri\Exception\ExceptionInterface as UriException;
use Laminas\Uri\Http as UriHttp;
use Magento\Framework\Phrase;

/**
 * Validates admin-configured ForumPay API and webhook URLs.
 */
class UrlValidator
{
    public const INVALID_URL_ERROR_CODE = 4022;

    public const REASON_NO_SCHEME = 'no_scheme';
    public const REASON_INVALID = 'invalid';
    public const REASON_SCHEME = 'scheme';
    public const REASON_CREDENTIALS = 'credentials';
    public const REASON_QUERY = 'query';
    public const REASON_FRAGMENT = 'fragment';
    public const REASON_QUERY_AND_FRAGMENT = 'query_and_fragment';

    /**
     * Check that the URL is a plain HTTPS base URL for the ForumPay API.
     *
     * @param string $url
     * @return bool
     */
    public function isAllowedApiUrl(string $url): bool
    {
        return $this->apiUrlReason($url) === null;
    }

    /**
     * Check that the URL is an HTTPS webhook URL.
     *
     * @param string $url
     * @return bool
     */
    public function isAllowedWebhookUrl(string $url): bool
    {
        return $this->webhookUrlReason($url) === null;
    }

    /**
     * Why the custom environment URL is rejected, or null when it is allowed.
     *
     * @param string $url
     * @return Phrase|null
     */
    public function apiUrlError(string $url): ?Phrase
    {
        $reason = $this->apiUrlReason($url);

        return $reason === null ? null : $this->message(__('Custom environment URL'), $reason);
    }

    /**
     * Why the webhook URL is rejected, or null when it is allowed.
     *
     * @param string $url
     * @return Phrase|null
     */
    public function webhookUrlError(string $url): ?Phrase
    {
        $reason = $this->webhookUrlReason($url);

        return $reason === null ? null : $this->message(__('Webhook URL'), $reason);
    }

    /**
     * Which rule the custom environment URL breaks.
     *
     * @param string $url
     * @return string|null One of the REASON_* constants, or null when the URL is allowed.
     */
    public function apiUrlReason(string $url): ?string
    {
        return $this->httpsUrlReason($url, false);
    }

    /**
     * Which rule the webhook URL breaks.
     *
     * @param string $url
     * @return string|null One of the REASON_* constants, or null when the URL is allowed.
     */
    public function webhookUrlReason(string $url): ?string
    {
        return $this->httpsUrlReason($url, true);
    }

    /**
     * The webhook route may carry a query string (e.g. ?act=webhook); the API base URL may not.
     *
     * @param string $url
     * @param bool $allowQuery
     * @return string|null
     */
    private function httpsUrlReason(string $url, bool $allowQuery): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return self::REASON_INVALID;
        }

        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            return self::REASON_NO_SCHEME;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return self::REASON_INVALID;
        }

        try {
            $uri = new UriHttp($url);
        } catch (UriException $e) {
            return self::REASON_INVALID;
        }

        if ((string) $uri->getHost() === '') {
            return self::REASON_INVALID;
        }

        if (strtolower((string) $uri->getScheme()) !== 'https') {
            return self::REASON_SCHEME;
        }

        if ($uri->getUserInfo() !== null) {
            return self::REASON_CREDENTIALS;
        }

        $hasQuery = !$allowQuery && $uri->getQuery() !== null;
        $hasFragment = $uri->getFragment() !== null;

        if ($hasQuery && $hasFragment) {
            return self::REASON_QUERY_AND_FRAGMENT;
        }
        if ($hasQuery) {
            return self::REASON_QUERY;
        }
        if ($hasFragment) {
            return self::REASON_FRAGMENT;
        }

        return null;
    }

    /**
     * Admin-facing message for a broken rule, starting with the field label.
     *
     * @param Phrase $field
     * @param string $reason
     * @return Phrase
     */
    private function message(Phrase $field, string $reason): Phrase
    {
        switch ($reason) {
            case self::REASON_NO_SCHEME:
            case self::REASON_SCHEME:
                return __('%1 must start with https://.', $field);
            case self::REASON_CREDENTIALS:
                return __('%1 must not contain a username or password.', $field);
            case self::REASON_QUERY:
                return __('%1 must not contain a query string (?...).', $field);
            case self::REASON_FRAGMENT:
                return __('%1 must not contain a fragment (#...).', $field);
            case self::REASON_QUERY_AND_FRAGMENT:
                return __('%1 must not contain a query string (?...) or a fragment (#...).', $field);
            default:
                return __('%1 is not a valid URL.', $field);
        }
    }
}
