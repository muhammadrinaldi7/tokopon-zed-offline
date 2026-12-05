<?php

namespace App\Support;

class ImeiValidator
{
    /**
     * Validasi format IMEI atau Serial Number dengan Luhn Checksum Algorithm.
     */
    public static function validate(string $input): array
    {
        $clean = strtoupper(trim(preg_replace('/[\s\-\.]/', '', $input)));
        if (empty($clean)) {
            return [
                'valid' => false,
                'clean' => '',
                'type' => 'empty',
                'message' => 'IMEI atau Serial Number tidak boleh kosong.',
            ];
        }

        if (!preg_match('/^[A-Z0-9]+$/', $clean)) {
            return [
                'valid' => false,
                'clean' => $clean,
                'type' => 'invalid_chars',
                'message' => 'Karakter tidak valid. Hanya angka dan huruf kapital tanpa simbol yang diperbolehkan.',
            ];
        }

        $length = strlen($clean);

        // Jika angka murni (Standar IMEI GSM)
        if (ctype_digit($clean)) {
            // Standar IMEI GSM Internasional: 15 digit (dengan Luhn Check Digit di digit ke-15)
            if ($length === 15) {
                $sum = 0;
                $parity = $length % 2;
                for ($i = 0; $i < $length; $i++) {
                    $digit = (int) $clean[$i];
                    if ($i % 2 === $parity) {
                        $digit *= 2;
                        if ($digit > 9) {
                            $digit -= 9;
                        }
                    }
                    $sum += $digit;
                }

                if ($sum % 10 !== 0) {
                    return [
                        'valid' => false,
                        'clean' => $clean,
                        'type' => 'imei_invalid_luhn',
                        'message' => 'Format IMEI 15 digit tidak valid (Luhn Checksum gagal). Ada kemungkinan angka salah ketik atau tertukar. Mohon periksa kembali fisik HP.',
                    ];
                }

                return [
                    'valid' => true,
                    'clean' => $clean,
                    'type' => 'imei_valid',
                    'message' => 'IMEI 15 Digit Valid (Luhn Passed)',
                ];
            }

            if ($length === 14) {
                // 14 digit IMEI tanpa check digit
                return [
                    'valid' => true,
                    'clean' => $clean,
                    'type' => 'imei_14_digit',
                    'message' => 'IMEI 14 Digit (Tanpa Check Digit)',
                ];
            }

            if ($length < 8 || $length > 18) {
                return [
                    'valid' => false,
                    'clean' => $clean,
                    'type' => 'invalid_length',
                    'message' => "Panjang Serial Number/IMEI tidak wajar ({$length} digit). Standar IMEI adalah 15 digit angka.",
                ];
            }

            return [
                'valid' => true,
                'clean' => $clean,
                'type' => 'numeric_sn',
                'message' => "Serial Number Numerik ({$length} digit)",
            ];
        }

        // Alfanumerik (misal Apple SN, laptop, aksesoris)
        if ($length >= 6 && $length <= 20) {
            return [
                'valid' => true,
                'clean' => $clean,
                'type' => 'alphanumeric_sn',
                'message' => "Serial Number Alfanumerik ({$length} karakter)",
            ];
        }

        return [
            'valid' => false,
            'clean' => $clean,
            'type' => 'invalid_sn',
            'message' => "Panjang Serial Number alfanumerik ({$length} karakter) tidak wajar (standar 6-20 karakter).",
        ];
    }
}
