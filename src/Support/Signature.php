<?php

namespace Creagia\Redsys\Support;

use InvalidArgumentException;
use RuntimeException;

class Signature
{
    public static function calculateSignature(
        string $encodedParameters,
        string $order,
        string $secretKey,
    ): string {
        // An empty order would derive an empty HMAC key, making the signature forgeable without the secret key.
        if ($order === '') {
            throw new InvalidArgumentException('Redsys: cannot calculate a signature for an empty order.');
        }

        $decodedSecretKey = base64_decode($secretKey);

        if ($decodedSecretKey === '') {
            throw new InvalidArgumentException('Redsys: the secret key cannot be empty.');
        }

        $paddedOrderLength = (int) ceil(strlen($order) / 8) * 8;

        $encryptedOrder = openssl_encrypt(
            str_pad($order, $paddedOrderLength, "\0"),
            'des-ede3-cbc',
            $decodedSecretKey,
            OPENSSL_RAW_DATA,
            "\0\0\0\0\0\0\0\0"
        );

        if ($encryptedOrder === false) {
            throw new RuntimeException('Redsys: could not derive the signature key. Is des-ede3-cbc available in OpenSSL?');
        }

        $key = substr($encryptedOrder, 0, $paddedOrderLength);

        return base64_encode(hash_hmac('sha256', $encodedParameters, $key, true));
    }
}
