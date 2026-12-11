<?php

declare(strict_types=1);

namespace Igne\Auth\EmailChange;

/**
 * What a "this wasn't me" link did.
 */
enum EmailChangeRevertOutcome
{
    /**
     * The change was still waiting for the new address, and stopped.
     */
    case Cancelled;

    /**
     * The change was confirmed, and the old address is back.
     */
    case Reverted;
}
