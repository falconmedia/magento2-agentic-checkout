<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Model\Http;

/**
 * Produces a stable JSON form: sorted object keys, preserved array order, integral floats as integers.
 */
class CanonicalJson
{
    /**
     * From raw.
     *
     * @param string $raw
     * @return string
     */
    public function fromRaw(string $raw): string
    {
        $decoded = json_decode($raw, false, 64);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Invalid JSON');
        }

        return $this->encode($decoded);
    }

    /**
     * Encode.
     *
     * @param mixed $value a value decoded with json_decode(..., false)
     * @return string
     */
    public function encode(mixed $value): string
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
            ksort($value, SORT_STRING);
            $parts = [];
            foreach ($value as $key => $item) {
                $parts[] = $this->scalar((string)$key) . ':' . $this->encode($item);
            }

            return '{' . implode(',', $parts) . '}';
        }
        if (is_array($value)) {
            return '[' . implode(',', array_map(fn ($item): string => $this->encode($item), $value)) . ']';
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int)$value;
        }

        return $this->scalar($value);
    }

    /**
     * Scalar.
     *
     * @param mixed $value
     * @return string
     */
    private function scalar(mixed $value): string
    {
        return (string)json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
