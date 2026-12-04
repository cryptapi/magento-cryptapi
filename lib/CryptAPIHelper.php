<?php

namespace Cryptapi\Cryptapi\lib;

class CryptAPIHelper
{
    private static $base_url = "https://api.cryptapi.io";
    private $own_address = null;
    private $payment_address = null;
    private $callback_url = null;
    private $coin = null;
    private $pending = false;
    private $parameters = [];

    public function __construct($coin, $own_address, $callback_url, $parameters = [], $pending = false)
    {
        $this->own_address = $own_address;
        $this->callback_url = $callback_url;
        $this->coin = $coin;
        $this->pending = $pending ? 1 : 0;
        $this->parameters = $parameters;
    }

    public function get_address()
    {

        if (empty($this->coin) || empty($this->callback_url) || empty($this->own_address)) {
            return null;
        }

        $callback_url = $this->callback_url;
        if (!empty($this->parameters)) {
            $req_parameters = http_build_query($this->parameters);
            $callback_url = "{$this->callback_url}?{$req_parameters}";
        }

        $ca_params = [
            'callback' => $callback_url,
            'address' => $this->own_address,
            'pending' => $this->pending,
            'post' => 1,
        ];

        $response = CryptAPIHelper::_request($this->coin, 'create', $ca_params);

        if (isset($response->status) && $response->status == 'success') {
            $this->payment_address = $response->address_in;

            return $response->address_in;
        }

        return null;
    }

    public function checklogs()
    {

        if (empty($this->coin) || empty($this->callback_url)) return null;

        $params = [
            'callback' => $this->callback_url,
        ];

        $response = CryptAPIHelper::_request($this->coin, 'logs', $params);

        if (isset($response->status) && $response->status == 'success') {
            return $response;
        }

        return null;
    }

    public function get_qrcode($value, $size)
    {
        if (empty($this->coin)) return null;

        if (empty($value)) {
            $params = [
                'address' => $this->payment_address,
                'size' => $size,
            ];
        } else {
            $params = [
                'address' => $this->payment_address,
                'value' => $value,
                'size' => $size,
            ];
        }

        $response = CryptAPIHelper::_request($this->coin, 'qrcode', $params);

        if (isset($response->status) && $response->status == 'success') {
            return ['qr_code' => $response->qr_code, 'uri' => $response->payment_uri];
        }

        return null;
    }

    public static function get_static_qrcode($address, $coin, $value, $size = 300, $timeout = 20)
    {
        if (empty($address)) {
            return null;
        }

        if (!empty($value)) {
            $params = [
                'address' => $address,
                // A small float would go out as "8.0E-5".
                'value' => is_float($value) ? number_format($value, 8, '.', '') : $value,
                'size' => $size,
            ];
        } else {
            $params = [
                'address' => $address,
                'size' => $size,
            ];
        }

        $response = CryptAPIHelper::_request($coin, 'qrcode', $params, false, $timeout);

        if (isset($response->status) && $response->status == 'success') {
            return ['qr_code' => $response->qr_code, 'uri' => $response->payment_uri];
        }

        return null;
    }

    public static function get_supported_coins()
    {
        $info = CryptAPIHelper::get_info(null, true);

        if (empty($info) || !is_array($info)) {
            return null;
        }

        unset($info['fee_tiers']);

        $coins = [];

        foreach ($info as $chain => $data) {
            if (!is_array($data)) {
                continue;
            }

            $is_base_coin = in_array('ticker', array_keys($data));
            if ($is_base_coin) {
                $coins[$chain] = $data['coin'];
                continue;
            }

            $base_ticker = "{$chain}_";
            foreach ($data as $token => $subdata) {
                // Skip anything that isn't a coin, such as strings in an
                // error reply.
                if (!is_array($subdata)) {
                    continue;
                }

                $chain_upper = strtoupper($chain);

                $coins[$base_ticker . $token] = "{$subdata['coin']} ({$chain_upper})";
            }
        }

        return $coins ?: null;
    }

    public static function get_info($coin = null, $assoc = false)
    {
        $params = [];

        if (empty($coin)) {
            $params['prices'] = '0';
        }

        $response = CryptAPIHelper::_request($coin, 'info', $params, $assoc);

        if (empty($coin) || (isset($response->status) && $response->status == 'success')) {
            return $response;
        }

        return null;
    }

    public static function get_pubkey()
    {
        $response = CryptAPIHelper::_request(null, 'pubkey');

        if (isset($response->status) && $response->status == 'success') {
            return $response->pubkey;
        }

        return null;
    }

    public static function process_callback($_get)
    {
        // Not every callback carries every field (pending ones have fewer), and
        // Magento turns a missing array key into an exception.
        $params = [
            'address_in' => isset($_get['address_in']) ? $_get['address_in'] : null,
            'address_out' => isset($_get['address_out']) ? $_get['address_out'] : null,
            'txid_in' => isset($_get['txid_in']) ? $_get['txid_in'] : null,
            'txid_out' => isset($_get['txid_out']) ? $_get['txid_out'] : null,
            'confirmations' => isset($_get['confirmations']) ? $_get['confirmations'] : null,
            'value' => isset($_get['value']) ? $_get['value'] : null,
            'value_coin' => isset($_get['value_coin']) ? $_get['value_coin'] : null,
            'value_forwarded' => isset($_get['value_forwarded']) ? $_get['value_forwarded'] : null,
            'value_forwarded_coin' => isset($_get['value_forwarded_coin']) ? $_get['value_forwarded_coin'] : null,
            'coin' => isset($_get['coin']) ? $_get['coin'] : null,
            'pending' => isset($_get['pending']) ? $_get['pending'] : false,
        ];

        foreach ($_get as $k => $v) {
            if (isset($params[$k])) continue;
            $params[$k] = $_get[$k];
        }

        foreach ($params as &$val) {
            $val = is_string($val) ? trim($val) : null;
        }

        return $params;
    }

    public static function get_conversion($from, $to, $value, $disable_conversion, $timeout = 20)
    {

        if ($disable_conversion) {
            return $value;
        }

        $params = [
            'from' => $from,
            'to' => $to,
            'value' => $value,
        ];

        $response = CryptAPIHelper::_request('', 'convert', $params, false, $timeout);

        if (isset($response->status) && $response->status == 'success') {
            return $response->value_coin;
        }

        return null;
    }

    public static function get_estimate($coin)
    {

        $params = [
            'addresses' => 1,
            'priority' => 'default',
        ];

        $response = CryptAPIHelper::_request($coin, 'estimate', $params);

        if (isset($response->status) && $response->status == 'success') {
            return $response->estimated_cost_currency;
        }

        return null;
    }

    public static function sig_fig($value, $digits)
    {
        $value = CryptAPIHelper::to_decimal($value);
        if (strpos($value, '.') !== false) {
            if ($value[0] != '-') {
                return bcadd($value, '0.' . str_repeat('0', $digits) . '5', $digits);
            }

            return bcsub($value, '0.' . str_repeat('0', $digits) . '5', $digits);
        }

        return $value;
    }

    /*
     * PHP prints small floats in exponent form (0.00008 becomes "8.0E-5"),
     * which bcmath rejects with an error.
     */
    public static function to_decimal($value)
    {
        $value = (string) $value;

        if (stripos($value, 'e') !== false) {
            return sprintf('%.18F', (float) $value);
        }

        return $value;
    }

    /*
     * A positive decimal string, or null. A failed API call returns null, and
     * 3.2.3 and earlier saved that as the order's total, so every stored total
     * goes through this before it is trusted.
     */
    public static function positive_amount($value, $digits = 8)
    {
        if (is_int($value) || is_float($value)) {
            $value = number_format($value, $digits, '.', '');
        }

        if (!is_string($value)) {
            return null;
        }

        $value = CryptAPIHelper::to_decimal(trim($value));

        if (!preg_match('/\A[0-9]+(\.[0-9]+)?\z/', $value)) {
            return null;
        }

        return bccomp($value, '0', $digits) > 0 ? $value : null;
    }

    private static function _request($coin, $endpoint, $params = [], $assoc = false, $timeout = 20)
    {

        $base_url = CryptAPIHelper::$base_url;

        if (!empty($params)) {
            $data = http_build_query($params);
        }

        if (!empty($coin)) {
            $coin = str_replace('_', '/', $coin);
            $url = "{$base_url}/{$coin}/{$endpoint}/";
        } else {
            $url = "{$base_url}/{$endpoint}/";
        }

        if (!empty($data)) {
            $url .= "?{$data}";
        }

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_HEADER, 0);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);

        $response = curl_exec($curl);

        if (curl_error($curl) || !$response) {
            return null;
        }

        return json_decode($response, $assoc);
    }
}
