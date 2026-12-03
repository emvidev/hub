<?php

namespace App\Enums;

enum UserType: string
{
    case Customer = 'customer';
    case AppOwner = 'app_owner';
}
