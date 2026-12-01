<?php

namespace ForumPay\PaymentGateway\Model\Payment;

/**
 * Evaluates API key permission lists returned by /me for Magento suitability.
 */
class ApiKeyPermissionsEvaluator
{
    public const STATUS_OK = 'OK';

    public const STATUS_MISSING_PERMISSIONS = 'MISSING_PERMISSIONS';

    public const STATUS_EXCESS_PERMISSIONS = 'EXCESS_PERMISSIONS';

    public const STATUS_UNKNOWN = 'UNKNOWN';

    private const REQUIRED_PERMISSIONS = ['can_sell'];

    /**
     * Evaluate API key permissions against the Magento-required set.
     *
     * @param array|null $permissions Null when the API omitted the field (legacy).
     * @return string
     */
    public function evaluate(?array $permissions): string
    {
        if ($permissions === null) {
            return self::STATUS_UNKNOWN;
        }

        if (array_diff(self::REQUIRED_PERMISSIONS, $permissions) !== []) {
            return self::STATUS_MISSING_PERMISSIONS;
        }

        if (array_diff($permissions, self::REQUIRED_PERMISSIONS) !== []) {
            return self::STATUS_EXCESS_PERMISSIONS;
        }

        return self::STATUS_OK;
    }
}
