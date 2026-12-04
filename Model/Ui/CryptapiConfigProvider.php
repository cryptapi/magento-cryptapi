<?php

namespace Cryptapi\Cryptapi\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\Escaper;
use Magento\Payment\Helper\Data as PaymentHelper;
use Cryptapi\Cryptapi\lib\CryptAPIHelper;

class CryptapiConfigProvider implements ConfigProviderInterface
{
    const CODE = 'cryptapi';

    protected $scopeConfig;
    protected $paymentHelper;
    protected $escaper;
    protected $cache;
    protected $serializer;

    public function __construct(
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        PaymentHelper                                      $paymentHelper,
        Escaper                                            $escaper,
        \Magento\Framework\App\CacheInterface              $cache,
        \Magento\Framework\Serialize\SerializerInterface   $serializer
    )
    {
        $this->escaper = $escaper;
        $this->scopeConfig = $scopeConfig;
        $this->paymentHelper = $paymentHelper;
        $this->cache = $cache;
        $this->serializer = $serializer;
    }

    public function getConfig() : array
    {
        return [
            'payment' => [
                self::CODE => [
                    'cryptocurrencies' => $this->getCryptocurrencies(),
                    'instructions' => $this->getInstructions(),
                ]
            ]
        ];
    }

    public function getInstructions(): \Magento\Framework\Phrase
    {
        return __('Pay with cryptocurrency');
    }

    public function getCryptocurrencies(): array
    {
        $cacheKey = \Cryptapi\Cryptapi\Model\Cache\Type::TYPE_IDENTIFIER;
        $cacheTag = \Cryptapi\Cryptapi\Model\Cache\Type::CACHE_TAG;

        $cached = $this->cache->load($cacheKey);
        $available_cryptos = $cached ? $this->serializer->unserialize($cached) : null;

        // An empty list is a valid entry too: it means the last lookup failed.
        if (!is_array($available_cryptos)) {
            try {
                $available_cryptos = CryptAPIHelper::get_supported_coins();
            } catch (\Throwable $e) {
                $available_cryptos = null;
            }

            // Keep a failed lookup for only 5 minutes: long enough that an outage
            // doesn't send every checkout load to the API (each try can wait 20 s),
            // short enough that checkout recovers soon after the API does.
            $this->cache->save(
                $this->serializer->serialize($available_cryptos ?: []),
                $cacheKey,
                [$cacheTag],
                $available_cryptos ? 86400 : 300
            );
        }

        if (empty($available_cryptos)) {
            return [];
        }

        $selected = json_decode((string)$this->scopeConfig->getValue('payment/cryptapi/supported_cryptocurrencies/cryptocurrencies', \Magento\Store\Model\ScopeInterface::SCOPE_STORE), true);

        $output = [];

        if (!empty($selected)) {
            foreach ($available_cryptos as $ticker => $coin) {
                foreach ($selected as $uuid => $data) {
                    if (!empty($data['cryptocurrency_address'])) { // Only coins with an address can be offered.
                        if ($ticker == $data['cryptocurrency'])
                            $output[] = [
                                'value' => $data['cryptocurrency'],
                                'type' => $coin,
                            ];
                    }
                }
            }
        }

        return $output;
    }
}
