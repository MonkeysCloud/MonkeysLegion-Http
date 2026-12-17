<?php

declare(strict_types=1);

namespace MonkeysLegion\Http\Security;

enum TrustedHeader: string
{
    case None = 'none';
    case XForwardedFor = 'x-forwarded-for';
}
