<?php

namespace Modules\Billing\Enums;

enum PayoutAccountType: string
{
    case Iban = 'iban';
    case BankAccount = 'bank_account';
}
