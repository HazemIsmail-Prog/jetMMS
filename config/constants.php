<?php

return [


    'bank_accounts_ids' => json_decode(env('BANK_ACCOUNTS_IDS', '[]')),

    'cash_disbursement_parent_accounts_ids' => json_decode(env('CASH_DISBURSEMENT_PARENT_ACCOUNTS_IDS', '[]')),

    'invoice_minimum_amount' => (float)env('INVOICE_MINIMUM_AMOUNT', 0),

   
];
