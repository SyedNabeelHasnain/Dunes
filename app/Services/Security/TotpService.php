<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Native RFC 6238 TOTP (SHA-1, 6-digit, 30s period) & Recovery Code Service
 * for Admin/Staff Two-Factor Authentication with zero external dependencies.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        $max = strlen(self::BASE32_ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, $max)];
        }

        return $secret;
    }

    public function buildOtpAuthUri(string $issuer, string $accountName, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$accountName);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            $label,
            rawurlencode($secret),
            rawurlencode($issuer)
        );
    }

    public function generateCode(string $base32Secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $secretBytes = $this->base32Decode($base32Secret);
        if ($secretBytes === '') {
            return str_repeat('0', $digits);
        }

        $timeSlice = (int) floor(($timestamp ?? time()) / $period);
        $timeBinary = pack('N*', 0).pack('N*', $timeSlice);
        $hmac = hash_hmac('sha1', $timeBinary, $secretBytes, true);
        $offset = ord(substr($hmac, -1)) & 0x0F;
        $hashPart = substr($hmac, $offset, 4);
        $value = unpack('N', $hashPart)[1] & 0x7FFFFFFF;
        $modulo = 10 ** $digits;

        return str_pad((string) ($value % $modulo), $digits, '0', STR_PAD_LEFT);
    }

    public function verifyCode(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        return $this->matchingTimeStep($base32Secret, $code, $window, $timestamp) !== null;
    }

    public function matchingTimeStep(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): ?int
    {
        $clean = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($clean) !== 6 || $this->base32Decode($base32Secret) === '') {
            return null;
        }

        $now = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            $expected = $this->generateCode($base32Secret, $now + ($i * 30));
            if (hash_equals($expected, $clean)) {
                return intdiv($now, 30) + $i;
            }
        }

        return null;
    }

    /**
     * Generate plaintext one-time recovery codes + their bcrypt hashes.
     *
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4));
            $plain[] = $code;
            $hashed[] = Hash::make($code);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Consume a single matching recovery code; returns updated hashed list or null if invalid.
     *
     * @param  list<string>  $hashedCodes
     * @return list<string>|null
     */
    public function consumeRecoveryCode(array $hashedCodes, string $inputCode): ?array
    {
        $normalized = strtoupper(trim($inputCode));
        if ($normalized === '') {
            return null;
        }

        foreach ($hashedCodes as $idx => $hash) {
            if (is_string($hash) && Hash::check($normalized, $hash)) {
                unset($hashedCodes[$idx]);

                return array_values($hashedCodes);
            }
        }

        return null;
    }

    private function base32Decode(string $input): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $input) ?? '');
        if ($clean === '') {
            return '';
        }

        $bits = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                return '';
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        $bitLen = strlen($bits);
        for ($i = 0; $i + 8 <= $bitLen; $i += 8) {
            $bytes .= chr((int) bindec(substr($bits, $i, 8)));
        }

        return $bytes;
    }
}
