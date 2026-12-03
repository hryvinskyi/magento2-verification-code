<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Api;

/**
 * The answer to a code or a link token, a closed set
 *
 * @api
 */
enum VerificationStatus: string
{
    /** The code or token is right and live; a verifying call has used it up */
    case Verified = 'verified';

    /** The code is not the one issued; the entry counted against the attempt limit */
    case Wrong = 'wrong';

    /** The lifetime has run out */
    case Expired = 'expired';

    /** Every allowed entry has been used */
    case Exhausted = 'exhausted';

    /** No such challenge or token, or it was already used, replaced or invalidated */
    case Unknown = 'unknown';
}
