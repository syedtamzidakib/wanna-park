<?php
/**
 * Encoder/decoder for the (simulated) LoRaWAN uplink of a parking sensor.
 *
 * Real LoRa sensors send a few bytes, not JSON. Our 4-byte frame:
 *   byte 0  flags : bit0 = vehicle present, bit1 = sensor fault, bits4-7 = frame type (1 = status)
 *   byte 1  battery percentage (0-100)
 *   byte 2-3 magnetic-field delta in µT (uint16, big-endian) — what a magnetometer measures
 *
 * Example: "11 5F 01 2C" → status frame, occupied, battery 95%, field delta 300 µT.
 *
 * Because both the simulator and a real gateway produce this same frame, the
 * backend does not care where the reading came from.
 */
declare(strict_types=1);

final class LoraCodec
{
    public const FRAME_STATUS = 0x1;

    public static function encode(bool $occupied, int $battery, bool $fault = false, ?int $fieldDelta = null): string
    {
        $flags = (self::FRAME_STATUS << 4) | ($occupied ? 0x01 : 0) | ($fault ? 0x02 : 0);
        $fieldDelta ??= $occupied ? random_int(180, 420) : random_int(2, 25);
        return strtoupper(bin2hex(pack('CCn', $flags, max(0, min(100, $battery)), max(0, min(65535, $fieldDelta)))));
    }

    /** @return array{occupied:bool,fault:bool,battery:int,field_delta:int} */
    public static function decode(string $hex): array
    {
        $hex = preg_replace('/[^0-9a-fA-F]/', '', $hex) ?? '';
        if (strlen($hex) !== 8) {
            throw new InvalidArgumentException('Payload must be exactly 4 bytes (8 hex characters).');
        }
        $u = unpack('Cflags/Cbattery/nfield', (string) hex2bin($hex));
        if (($u['flags'] >> 4) !== self::FRAME_STATUS) {
            throw new InvalidArgumentException('Unknown frame type.');
        }
        return [
            'occupied'    => (bool) ($u['flags'] & 0x01),
            'fault'       => (bool) ($u['flags'] & 0x02),
            'battery'     => min(100, (int) $u['battery']),
            'field_delta' => (int) $u['field'],
        ];
    }
}
