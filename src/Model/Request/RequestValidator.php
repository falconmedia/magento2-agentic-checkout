<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Request;

use FalconMedia\AgenticCheckout\Model\Api\ApiException;

/**
 * Whitelists and type-checks request bodies. Unknown keys are rejected, null and absent stay distinct.
 */
class RequestValidator
{
    private const MAX_ITEMS = 100;
    private const MAX_QUANTITY = 10000;

    /**
     * Decodes a JSON object body. An empty body becomes an empty array.
     *
     * @param string $raw
     * @return array<string, mixed>
     */
    public function decode(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true, 32);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data) || ($data !== [] && array_is_list($data))) {
            throw $this->invalid('invalid_json', __('The request body must be a JSON object.'), '$');
        }

        return $data;
    }

    /**
     * Validate create.
     *
     * @param array $data
     * @return array<string, mixed>
     */
    public function validateCreate(array $data): array
    {
        $this->allowKeys($data, ['items', 'buyer', 'fulfillment_details', 'affiliate_attribution']);
        if (!array_key_exists('items', $data)) {
            throw $this->invalid('missing', __('The items field is required.'), '$.items');
        }
        $out = ['items' => $this->items($data['items'], true)];
        $this->copyOptional($data, $out);

        return $out;
    }

    /**
     * Validate update.
     *
     * @param array $data
     * @return array<string, mixed>
     */
    public function validateUpdate(array $data): array
    {
        $this->allowKeys(
            $data,
            ['items', 'buyer', 'fulfillment_details', 'selected_fulfillment_options', 'affiliate_attribution']
        );
        $out = [];
        if (array_key_exists('items', $data)) {
            $out['items'] = $this->items($data['items'], false);
        }
        if (array_key_exists('selected_fulfillment_options', $data)) {
            $out['selected_fulfillment_options'] = $this->selectedOptions($data['selected_fulfillment_options']);
        }
        $this->copyOptional($data, $out);

        return $out;
    }

    /**
     * Validate complete.
     *
     * @param array $data
     * @return array<string, mixed>
     */
    public function validateComplete(array $data): array
    {
        $this->allowKeys($data, ['buyer', 'payment_data', 'affiliate_attribution', 'authentication_result']);
        if (!array_key_exists('payment_data', $data)) {
            throw $this->invalid('missing', __('The payment_data field is required.'), '$.payment_data');
        }
        $out = ['payment_data' => $this->paymentData($data['payment_data'])];
        if (array_key_exists('buyer', $data)) {
            $out['buyer'] = $data['buyer'] === null ? null : $this->buyer($data['buyer']);
        }
        if (array_key_exists('authentication_result', $data)) {
            $out['authentication_result'] = $this->object($data['authentication_result'], '$.authentication_result');
        }

        return $out;
    }

    /**
     * Validate cancel.
     *
     * @param array $data
     * @return array<string, mixed>
     */
    public function validateCancel(array $data): array
    {
        $this->allowKeys($data, ['intent_trace']);

        return [];
    }

    /**
     * Buyer.
     *
     * @param mixed $value
     * @return array{first_name: string, last_name: string, email: string, phone_number?: string}
     */
    public function buyer(mixed $value): array
    {
        $buyer = $this->object($value, '$.buyer');
        $this->allowKeys($buyer, ['first_name', 'last_name', 'email', 'phone_number'], '$.buyer');
        $out = [];
        foreach (['first_name', 'last_name', 'email'] as $key) {
            $out[$key] = $this->string($buyer[$key] ?? null, '$.buyer.' . $key, 1, 255, true);
        }
        if (filter_var($out['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw $this->invalid('invalid', __('The buyer email address is not valid.'), '$.buyer.email');
        }
        if (isset($buyer['phone_number'])) {
            $out['phone_number'] = $this->phone($buyer['phone_number'], '$.buyer.phone_number');
        }

        return $out;
    }

    /**
     * Fulfillment details.
     *
     * @param mixed $value
     * @return array<string, mixed>
     */
    public function fulfillmentDetails(mixed $value): array
    {
        $details = $this->object($value, '$.fulfillment_details');
        $this->allowKeys($details, ['name', 'phone_number', 'email', 'address'], '$.fulfillment_details');
        $out = [];
        if (isset($details['name'])) {
            $out['name'] = $this->string($details['name'], '$.fulfillment_details.name', 1, 255);
        }
        if (isset($details['phone_number'])) {
            $out['phone_number'] = $this->phone($details['phone_number'], '$.fulfillment_details.phone_number');
        }
        if (isset($details['email'])) {
            $email = $this->string($details['email'], '$.fulfillment_details.email', 1, 255);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw $this->invalid('invalid', __('The email address is not valid.'), '$.fulfillment_details.email');
            }
            $out['email'] = $email;
        }
        if (isset($details['address'])) {
            $out['address'] = $this->address($details['address'], '$.fulfillment_details.address');
        }

        return $out;
    }

    /**
     * Address.
     *
     * @param mixed $value
     * @param string $path
     * @return array<string, string>
     */
    public function address(mixed $value, string $path): array
    {
        $address = $this->object($value, $path);
        $this->allowKeys($address, ['name', 'line_one', 'line_two', 'city', 'state', 'country', 'postal_code'], $path);
        $out = [
            'name' => $this->string($address['name'] ?? '', $path . '.name', 0, 255),
            'line_one' => $this->string($address['line_one'] ?? null, $path . '.line_one', 1, 255, true),
            'line_two' => $this->string($address['line_two'] ?? '', $path . '.line_two', 0, 255),
            'city' => $this->string($address['city'] ?? null, $path . '.city', 1, 128, true),
            'state' => $this->string($address['state'] ?? '', $path . '.state', 0, 128),
            'country' => strtoupper($this->string($address['country'] ?? null, $path . '.country', 2, 2, true)),
            'postal_code' => $this->string($address['postal_code'] ?? null, $path . '.postal_code', 1, 32, true),
        ];
        if (!preg_match('/^[A-Z]{2}$/', $out['country'])) {
            throw $this->invalid('invalid', __('The country must be an ISO 3166-1 alpha-2 code.'), $path . '.country');
        }

        return $out;
    }

    /**
     * Copy optional.
     *
     * @param array $data
     * @param array $out
     */
    private function copyOptional(array $data, array &$out): void
    {
        if (array_key_exists('buyer', $data)) {
            $out['buyer'] = $data['buyer'] === null ? null : $this->buyer($data['buyer']);
        }
        if (array_key_exists('fulfillment_details', $data)) {
            $out['fulfillment_details'] = $data['fulfillment_details'] === null
                ? null
                : $this->fulfillmentDetails($data['fulfillment_details']);
        }
        if (array_key_exists('affiliate_attribution', $data)) {
            $this->object($data['affiliate_attribution'], '$.affiliate_attribution');
        }
    }

    /**
     * Items.
     *
     * @param mixed $value
     * @param bool $requireOne
     * @return array<int, array{id: string, quantity: int}>
     */
    private function items(mixed $value, bool $requireOne): array
    {
        if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
            throw $this->invalid('invalid', __('The items field must be a list.'), '$.items');
        }
        if (($requireOne && $value === []) || count($value) > self::MAX_ITEMS) {
            throw $this->invalid('invalid', __('The items list has an invalid size.'), '$.items');
        }
        $out = [];
        foreach ($value as $index => $item) {
            $path = '$.items[' . $index . ']';
            $item = $this->object($item, $path);
            $this->allowKeys($item, ['id', 'quantity'], $path);
            $quantity = $item['quantity'] ?? null;
            if (!is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw $this->invalid('invalid', __('The quantity must be a positive integer.'), $path . '.quantity');
            }
            $out[] = ['id' => $this->string($item['id'] ?? null, $path . '.id', 1, 64, true), 'quantity' => $quantity];
        }

        return $out;
    }

    /**
     * Accepts the nested form of the 2026-01-16 schema and the flat form of the RFC examples.
     *
     * @param mixed $value
     * @return array<int, array{type: string, option_id: string, item_ids: string[]}>
     */
    private function selectedOptions(mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && !array_is_list($value)) || count($value) > self::MAX_ITEMS) {
            throw $this->invalid(
                'invalid',
                __('The selected fulfillment options must be a list.'),
                '$.selected_fulfillment_options'
            );
        }
        $out = [];
        foreach ($value as $index => $option) {
            $path = '$.selected_fulfillment_options[' . $index . ']';
            $option = $this->object($option, $path);
            $this->allowKeys($option, ['type', 'shipping', 'digital', 'option_id', 'item_ids'], $path);
            $type = $this->string($option['type'] ?? 'shipping', $path . '.type', 1, 32);
            if (!in_array($type, ['shipping', 'digital'], true)) {
                throw $this->invalid('invalid', __('The fulfillment type is not supported.'), $path . '.type');
            }
            $inner = isset($option[$type]) ? $this->object($option[$type], $path . '.' . $type) : $option;
            $itemIds = $inner['item_ids'] ?? [];
            if (!is_array($itemIds) || !array_is_list($itemIds) || count($itemIds) > self::MAX_ITEMS) {
                throw $this->invalid('invalid', __('The item_ids field must be a list.'), $path . '.item_ids');
            }
            $out[] = [
                'type' => $type,
                'option_id' => $this->string($inner['option_id'] ?? null, $path . '.option_id', 1, 128, true),
                'item_ids' => array_map(
                    fn ($id): string => $this->string($id, $path . '.item_ids', 1, 64, true),
                    $itemIds
                ),
            ];
        }

        return $out;
    }

    /**
     * Keeps only the routing fields of the payment data. Credentials stay inside the handler call and are never stored.
     *
     * @param mixed $value
     * @return array<string, mixed>
     */
    private function paymentData(mixed $value): array
    {
        $data = $this->object($value, '$.payment_data');
        $this->allowKeys($data, ['handler_id', 'instrument', 'token', 'provider', 'billing_address'], '$.payment_data');
        $out = $data;
        if (isset($data['handler_id'])) {
            $handlerId = $this->string($data['handler_id'], '$.payment_data.handler_id', 1, 64);
            if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $handlerId)) {
                throw $this->invalid('invalid', __('The handler id is not valid.'), '$.payment_data.handler_id');
            }
            $out['handler_id'] = $handlerId;
        }
        if (isset($data['billing_address'])) {
            $out['billing_address'] = $this->address($data['billing_address'], '$.payment_data.billing_address');
        }

        return $out;
    }

    /**
     * Object.
     *
     * @param mixed $value
     * @param string $path
     * @return array<string, mixed>
     */
    private function object(mixed $value, string $path): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->invalid('invalid', __('The field must be an object.'), $path);
        }

        return $value;
    }

    /**
     * String.
     *
     * @param mixed $value
     * @param string $path
     * @param int $min
     * @param int $max
     * @param bool $required
     * @return string
     */
    private function string(mixed $value, string $path, int $min, int $max, bool $required = false): string
    {
        if ($value === null && $required) {
            throw $this->invalid('missing', __('The field is required.'), $path);
        }
        if (!is_string($value) || mb_strlen($value) < $min || mb_strlen($value) > $max
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)
        ) {
            throw $this->invalid('invalid', __('The field has an invalid value.'), $path);
        }

        return trim($value);
    }

    /**
     * Phone.
     *
     * @param mixed $value
     * @param string $path
     * @return string
     */
    private function phone(mixed $value, string $path): string
    {
        $phone = $this->string($value, $path, 3, 32);
        if (!preg_match('/^[0-9+()\-.\s]+$/', $phone)) {
            throw $this->invalid('invalid', __('The phone number is not valid.'), $path);
        }

        return $phone;
    }

    /**
     * Allow keys.
     *
     * @param array $data
     * @param string[] $allowed
     * @param string $prefix
     */
    private function allowKeys(array $data, array $allowed, string $prefix = '$'): void
    {
        foreach (array_keys($data) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw $this->invalid(
                    'invalid',
                    __('Unknown field.'),
                    $prefix . '.' . preg_replace('/[^A-Za-z0-9_]/', '', (string)$key)
                );
            }
        }
    }

    /**
     * Invalid.
     *
     * @param string $code
     * @param \Magento\Framework\Phrase $message
     * @param string $param
     * @return ApiException
     */
    private function invalid(string $code, \Magento\Framework\Phrase $message, string $param): ApiException
    {
        return new ApiException(400, ApiException::TYPE_INVALID_REQUEST, $code, $message->render(), $param);
    }
}
