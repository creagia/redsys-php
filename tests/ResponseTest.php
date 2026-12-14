<?php

it('can validate a valid signature', function (
    \Creagia\Redsys\RedsysClient $redsysClient,
    int $paymentRequestAmount,
    \Creagia\Redsys\RedsysFakeGateway $redsysFakeGateway
) {
    $responsePost = $redsysFakeGateway->getResponse('0000');

    $redsysNotification = new \Creagia\Redsys\RedsysResponse($redsysClient);
    $redsysNotification->setParametersFromResponse($responsePost);
    $result = $redsysNotification->checkResponse();

    expect($result->amount)->toBe($paymentRequestAmount);
})->with('gateway');

it('fails if signatures differ', function (
    \Creagia\Redsys\RedsysClient $redsysClient,
    int $paymentRequestAmount,
    \Creagia\Redsys\RedsysFakeGateway $redsysFakeGateway
) {
    $responsePost = $redsysFakeGateway->getResponse('0000');
    $responsePost['Ds_Signature'] = "123";

    $redsysNotification = new \Creagia\Redsys\RedsysResponse($redsysClient);
    $redsysNotification->setParametersFromResponse($responsePost);
    $redsysNotification->checkResponse();
})
    ->with('gateway')
    ->throws(\Creagia\Redsys\Exceptions\InvalidRedsysResponseException::class, 'does not match');

it('throws an exception if invalid response from Redsys', function (
    \Creagia\Redsys\RedsysClient $redsysClient,
    int $paymentRequestAmount,
    \Creagia\Redsys\RedsysFakeGateway $redsysFakeGateway
) {
    $redsysNotification = new \Creagia\Redsys\RedsysResponse($redsysClient);
    $redsysNotification->setParametersFromResponse([]);
    $redsysNotification->checkResponse();
})
    ->with('gateway')
    ->throws(\Creagia\Redsys\Exceptions\InvalidRedsysResponseException::class);

it('throws an exception if denied response from Redsys', function (
    \Creagia\Redsys\RedsysClient $redsysClient,
    int $paymentRequestAmount,
    \Creagia\Redsys\RedsysFakeGateway $redsysFakeGateway
) {
    $responsePost = $redsysFakeGateway->getResponse('0184');

    $redsysNotification = new \Creagia\Redsys\RedsysResponse($redsysClient);
    $redsysNotification->setParametersFromResponse($responsePost);
    $redsysNotification->checkResponse();
})
    ->with('gateway')
    ->throws(\Creagia\Redsys\Exceptions\DeniedRedsysPaymentResponseException::class);

$redsysClient = new \Creagia\Redsys\RedsysClient(
    merchantCode: 123123,
    secretKey: 123123,
    terminal: 1,
    environment: \Creagia\Redsys\Enums\Environment::Production,
);

dataset('gateway', [
    [
        $redsysClient,
        $paymentRequestAmount = 123_12,
        function () use ($redsysClient, $paymentRequestAmount) {
            $redsysRequest = \Creagia\Redsys\RedsysRequest::create(
                $redsysClient,
                new \Creagia\Redsys\Support\RequestParameters(
                    amountInCents: $paymentRequestAmount,
                    transactionType: \Creagia\Redsys\Enums\TransactionType::Autorizacion,
                    currency: \Creagia\Redsys\Enums\Currency::EUR,
                    order: 9999,
                )
            );

            return $this->redsysFakeGateway = new \Creagia\Redsys\RedsysFakeGateway(
                $redsysRequest->getRequestFieldsArray(),
                123123
            );
        },
    ],
    [
        $redsysClient,
        $paymentRequestAmount = 0,
        function () use ($redsysClient, $paymentRequestAmount) {
            $redsysRequest = \Creagia\Redsys\RedsysRequest::create(
                $redsysClient,
                new \Creagia\Redsys\Support\RequestParameters(
                    amountInCents: $paymentRequestAmount,
                    transactionType: \Creagia\Redsys\Enums\TransactionType::Autorizacion,
                    currency: \Creagia\Redsys\Enums\Currency::EUR,
                    order: 9999,
                )
            );

            return $this->redsysFakeGateway = new \Creagia\Redsys\RedsysFakeGateway(
                $redsysRequest->getRequestFieldsArray(),
                123123
            );
        },
    ],
]);

it('rejects a notification signed with an empty order', function (mixed $order) {
    $redsysClient = new \Creagia\Redsys\RedsysClient(
        merchantCode: 123123,
        secretKey: 123123,
        terminal: 1,
        environment: \Creagia\Redsys\Enums\Environment::Production,
    );

    $merchantParameters = base64_encode(json_encode([
        'Ds_Order' => $order,
        'Ds_Response' => '0000',
        'Ds_Amount' => '100000',
        'Ds_Currency' => '978',
        'Ds_MerchantCode' => '123123',
        'Ds_Terminal' => '1',
        'Ds_SecurePayment' => '1',
    ]));

    $redsysNotification = new \Creagia\Redsys\RedsysResponse($redsysClient);
    $redsysNotification->setParametersFromResponse([
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        'Ds_MerchantParameters' => $merchantParameters,
        'Ds_Signature' => base64_encode(hash_hmac('sha256', $merchantParameters, '', true)),
    ]);
    $redsysNotification->checkResponse();
})
    ->with(['empty string' => '', 'false' => false])
    ->throws(\Creagia\Redsys\Exceptions\InvalidRedsysResponseException::class, 'Missing order');

it('refuses to calculate a signature for an empty order', function () {
    \Creagia\Redsys\Support\Signature::calculateSignature('parameters', '', 'sq7HjrUOBfKmC576ILgskD5srU870gJ7');
})->throws(InvalidArgumentException::class, 'empty order');

it('refuses to calculate a signature with an empty secret key', function (string $secretKey) {
    \Creagia\Redsys\Support\Signature::calculateSignature('parameters', '123456789012', $secretKey);
})
    ->with(['empty' => '', 'only invalid characters' => '!!!!'])
    ->throws(InvalidArgumentException::class, 'secret key cannot be empty');

it('keeps accepting secret keys with characters ignored by base64 decoding', function (string $secretKey) {
    $signature = \Creagia\Redsys\Support\Signature::calculateSignature(
        'eyJEU19NRVJDSEFOVF9BTU9VTlQiOiIxNDUifQ==',
        '123456789012',
        $secretKey,
    );

    expect($signature)->toBe('SQjeeOWsUBErqyHGhO+05fS9sNWo/TCd1N/SmQkwZ5Y=');
})->with([
    'quoted' => '"sq7HjrUOBfKmC576ILgskD5srU870gJ7"',
    'extra padding' => 'sq7HjrUOBfKmC576ILgskD5srU870gJ7=',
    'trailing newline' => "sq7HjrUOBfKmC576ILgskD5srU870gJ7\n",
]);

it('keeps calculating the same signature for valid orders', function () {
    $signature = \Creagia\Redsys\Support\Signature::calculateSignature(
        'eyJEU19NRVJDSEFOVF9BTU9VTlQiOiIxNDUifQ==',
        '123456789012',
        'sq7HjrUOBfKmC576ILgskD5srU870gJ7',
    );

    expect($signature)->toBe('SQjeeOWsUBErqyHGhO+05fS9sNWo/TCd1N/SmQkwZ5Y=');
});
