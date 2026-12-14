<?php

beforeEach(function () {
    $this->redsysClient = new \Creagia\Redsys\RedsysClient(
        merchantCode: 123123,
        secretKey: 123123,
        terminal: 1,
        environment: \Creagia\Redsys\Enums\Environment::Production,
    );

    $redsysRequest = \Creagia\Redsys\RedsysRequest::create(
        $this->redsysClient,
        new \Creagia\Redsys\Support\RequestParameters(
            amountInCents: $this->paymentRequestAmount = 123_12,
            order: 9999,
            currency: \Creagia\Redsys\Enums\Currency::EUR,
            transactionType: \Creagia\Redsys\Enums\TransactionType::AutenticacionPuce,
        )
    );

    $this->redsysFakeGateway = new \Creagia\Redsys\RedsysFakeGateway($redsysRequest->getRequestFieldsArray(), 123123);
});

it('can validate a valid signature', function () {
    $responsePost = $this->redsysFakeGateway->getResponse('0000');

    $redsysNotification = new \Creagia\Redsys\RedsysNotification($this->redsysClient);
    $redsysNotification->setParametersFromResponse($responsePost);
    $result = $redsysNotification->checkResponse();

    expect($result->amount)->toBe($this->paymentRequestAmount);
});

it('fails if signatures differ', function () {
    $responsePost = $this->redsysFakeGateway->getResponse('0000');
    $responsePost['Ds_Signature'] = "123";

    $redsysNotification = new \Creagia\Redsys\RedsysNotification($this->redsysClient);
    $redsysNotification->setParametersFromResponse($responsePost);
    $redsysNotification->checkResponse();
})->throws(\Creagia\Redsys\Exceptions\InvalidRedsysNotification::class, 'does not match');

it('throws an exception if invalid response from Redsys', function () {
    $redsysNotification = new \Creagia\Redsys\RedsysNotification($this->redsysClient);
    $redsysNotification->setParametersFromResponse([]);
    $redsysNotification->checkResponse();
})->throws(\Creagia\Redsys\Exceptions\InvalidRedsysNotification::class);

it('throws an exception if denied response from Redsys', function () {
    $responsePost = $this->redsysFakeGateway->getResponse('0184');

    $redsysNotification = new \Creagia\Redsys\RedsysNotification($this->redsysClient);
    $redsysNotification->setParametersFromResponse($responsePost);
    $redsysNotification->checkResponse();
})->throws(\Creagia\Redsys\Exceptions\DeniedRedsysPaymentNotification::class);

it('rejects a notification signed with an empty order', function (mixed $order) {
    $merchantParameters = base64_encode(json_encode([
        'Ds_Date' => '13/12/2026',
        'Ds_Hour' => '10:00',
        'Ds_Order' => $order,
        'Ds_Response' => '0000',
        'Ds_Amount' => '100000',
        'Ds_Currency' => '978',
        'Ds_MerchantCode' => '123123',
        'Ds_Terminal' => '1',
        'Ds_SecurePayment' => '1',
    ]));

    $redsysNotification = new \Creagia\Redsys\RedsysNotification($this->redsysClient);
    $redsysNotification->setParametersFromResponse([
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        'Ds_MerchantParameters' => $merchantParameters,
        'Ds_Signature' => base64_encode(hash_hmac('sha256', $merchantParameters, '', true)),
    ]);
    $redsysNotification->checkResponse();
})
    ->with(['empty string' => '', 'false' => false])
    ->throws(\Creagia\Redsys\Exceptions\InvalidRedsysNotification::class, 'Missing order');

it('refuses to calculate a signature for an empty order', function () {
    \Creagia\Redsys\Support\Signature::calculateSignature('parameters', '', 'sq7HjrUOBfKmC576ILgskD5srU870gJ7');
})->throws(InvalidArgumentException::class, 'empty order');

it('refuses to calculate a signature with an empty secret key', function (string $secretKey) {
    \Creagia\Redsys\Support\Signature::calculateSignature('parameters', '123456789012', $secretKey);
})
    ->with(['empty' => '', 'only invalid characters' => '!!!!'])
    ->throws(InvalidArgumentException::class, 'secret key cannot be empty');

it('keeps calculating the same signature for valid orders', function () {
    $signature = \Creagia\Redsys\Support\Signature::calculateSignature(
        'eyJEU19NRVJDSEFOVF9BTU9VTlQiOiIxNDUifQ==',
        '123456789012',
        'sq7HjrUOBfKmC576ILgskD5srU870gJ7',
    );

    expect($signature)->toBe('SQjeeOWsUBErqyHGhO+05fS9sNWo/TCd1N/SmQkwZ5Y=');
});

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
