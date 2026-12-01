<?php

declare(strict_types=1);

namespace App\Service;

final class PolylineGeometry
{
    private const PRECISION = 100000.0;

    public function encode(array $points): string
    {
        $previousLatitude = 0;
        $previousLongitude = 0;
        $encoded = '';

        foreach ($this->normalizePoints($points) as $point) {
            $latitude = (int) round($point['y'] * self::PRECISION);
            $longitude = (int) round($point['x'] * self::PRECISION);

            $encoded .= $this->encodeValue($latitude - $previousLatitude);
            $encoded .= $this->encodeValue($longitude - $previousLongitude);

            $previousLatitude = $latitude;
            $previousLongitude = $longitude;
        }

        return $encoded;
    }

    public function decode(string $polyline): array
    {
        $points = [];
        $index = 0;
        $latitude = 0;
        $longitude = 0;
        $length = strlen($polyline);

        while ($index < $length) {
            [$latitude, $index] = $this->decodeValue($polyline, $index, $latitude);
            [$longitude, $index] = $this->decodeValue($polyline, $index, $longitude);

            $points[] = [
                'x' => round($longitude / self::PRECISION, 6),
                'y' => round($latitude / self::PRECISION, 6),
            ];
        }

        return $points;
    }

    private function normalizePoints(array $points): array
    {
        $normalized = [];

        foreach ($points as $point) {
            if (!is_array($point)) {
                continue;
            }

            if (array_key_exists('x', $point) && array_key_exists('y', $point)) {
                $normalized[] = [
                    'x' => (float) $point['x'],
                    'y' => (float) $point['y'],
                ];

                continue;
            }

            if (count($point) >= 2) {
                $normalized[] = [
                    'x' => (float) $point[0],
                    'y' => (float) $point[1],
                ];
            }
        }

        return $normalized;
    }

    private function encodeValue(int $value): string
    {
        $value = $value < 0 ? (~$value << 1) | 1 : $value << 1;
        $encoded = '';

        do {
            $chunk = $value & 0x1F;
            $value >>= 5;

            if ($value > 0) {
                $chunk |= 0x20;
            }

            $encoded .= chr($chunk + 63);
        } while ($value > 0);

        return $encoded;
    }

    private function decodeValue(string $polyline, int $index, int $previous): array
    {
        $result = 0;
        $shift = 0;
        $length = strlen($polyline);

        do {
            if ($index >= $length) {
                throw new \InvalidArgumentException('Invalid encoded polyline.');
            }

            $byte = ord($polyline[$index++]) - 63;
            $result |= ($byte & 0x1F) << $shift;
            $shift += 5;
        } while ($byte >= 0x20);

        $value = ($result & 1) !== 0 ? ~($result >> 1) : $result >> 1;

        return [$previous + $value, $index];
    }
}
