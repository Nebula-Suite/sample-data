<?php

declare(strict_types=1);

namespace Nebula\SampleData\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * The sample cannot be deployed on this shop as it stands: a module it writes through is not
 * enabled, the profile does not load or is invalid, or another run holds the profile. Thrown
 * before anything is written, so the message only has to say what to fix.
 */
class NotReadyException extends LocalizedException
{
}
