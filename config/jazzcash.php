<?php

return [
    'merchant_id' => env('JAZZCASH_MERCHANT_ID'),
    'password'    => env('JAZZCASH_PASSWORD'),
    'salt'        => env('JAZZCASH_INTEGERITY_SALT'),
    'merchant_mpin' => env('JAZZCASH_MERCHANT_MPIN', ''),
    'sub_merchant_name' => env('JAZZCASH_SUB_MERCHANT_NAME', 'MEEZANSERVICES'),
    'return_url' => env('JAZZCASH_RETURN_URL', ''),
    'env'         => env('JAZZCASH_ENV', 'sandbox'),

    'endpoints' => [
        'sandbox' => [
            'mwallet' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v2/rest/payments/m-wallet',
            'status'  => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v2/rest/payments/status/inquiry',
            'refund'  => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v1/rest/payments/m-wallet/refund',
        ],
        'production' => [
            'mwallet' => 'https://pgw.jazzcash.com.pk/api/payment/DoTransaction',
            'status'  => 'https://pgw.jazzcash.com.pk/ApplicationAPI/API/PaymentInquiry/Inquire',
            'refund'  => 'https://pgw.jazzcash.com.pk/api/Purchase/domwalletrefundtransaction',
        ],
    ],
];
