<?php

return [
    'merchant_id' => env('JAZZCASH_MERCHANT_ID'),
    'password'    => env('JAZZCASH_PASSWORD'),
    'salt'        => env('JAZZCASH_INTEGRITY_SALT', env('JAZZCASH_INTEGERITY_SALT')),
    'merchant_mpin' => env('JAZZCASH_MERCHANT_MPIN', ''),
    'sub_merchant_name' => env('JAZZCASH_SUB_MERCHANT_NAME', 'MEEZANSERVICES'),
    'return_url' => env('JAZZCASH_RETURN_URL', ''),
    'env'         => env('JAZZCASH_PAYMENTMODE', env('JAZZCASH_ENV', 'sandbox')),

    'endpoints' => [
        'sandbox' => [
            'mwallet' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v2/rest/payments/m-wallet',
            'status'  => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v2/rest/payments/status/inquiry',
            'refund'  => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v1/rest/payments/m-wallet/refund',
            'wallet_token_inquiry' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/payment/api/v1/mobile-tokens/inquiry',
            'wallet_linking' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/WalletLinkingPortal/wallet/LinkWallet',
            'wallet_token_pay' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v4/rest/payments/m-wallet',
            'wallet_token_status' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v1/rest/payments/status/inquiry',
            'wallet_token_delete' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/payment/api/v1/mobile-tokens/delete',
        ],
        'production' => [
            'mwallet' => 'https://pgw.jazzcash.com.pk/api/payment/DoTransaction',
            'status'  => 'https://pgw.jazzcash.com.pk/ApplicationAPI/API/PaymentInquiry/Inquire',
            'refund'  => 'https://pgw.jazzcash.com.pk/api/Purchase/domwalletrefundtransaction',
            // JazzCash V4.0 wallet token production endpoints
            'wallet_token_inquiry' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/payment/api/v1/mobile-tokens/inquiry',
            'wallet_linking' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/WalletLinkingPortal/wallet/LinkWallet',
            'wallet_token_pay' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v4/rest/payments/m-wallet',
            'wallet_token_status' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/api/v1/rest/payments/status/inquiry',
            'wallet_token_delete' => 'https://onlinepayments.jazzcash.com.pk/payment-orchestrator/payment/api/v1/mobile-tokens/delete',
            'merchant_balance' => 'https://pgw.jazzcash.com.pk/api/payment/BalanceInquiry',
        ],
    ],
];
