<?php

namespace ForumPay\PaymentGateway\Model\Config\Backend;

use ForumPay\PaymentGateway\Helper\UrlValidator;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ValidateWebhookUrl extends Value
{
    /**
     * @var UrlValidator
     */
    private UrlValidator $urlValidator;

    /**
     * @param \Magento\Framework\Model\Context $context
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $config
     * @param \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList
     * @param UrlValidator $urlValidator
     * @param \Magento\Framework\Model\ResourceModel\AbstractResource|null $resource
     * @param \Magento\Framework\Data\Collection\AbstractDb|null $resourceCollection
     * @param array $data
     */
    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\App\Config\ScopeConfigInterface $config,
        \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList,
        UrlValidator $urlValidator,
        \Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        \Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        $this->urlValidator = $urlValidator;
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Require an HTTPS URL when a webhook URL is set.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $postedWebhookUrl = trim((string) $this->getValue());
        $this->setValue($postedWebhookUrl);

        if ($postedWebhookUrl !== '' && ($error = $this->urlValidator->webhookUrlError($postedWebhookUrl)) !== null) {
            throw new LocalizedException($error);
        }

        return parent::beforeSave();
    }
}
