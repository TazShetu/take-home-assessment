<?php

namespace App\Enums;

/**
 * What we did with a Pixelforge webhook event.
 */
enum PixelforgeEventOutcome: string
{
    /** The event moved its generation forward. */
    case Applied = 'applied';

    /** The generation was already at this status or further along, so nothing changed. */
    case Stale = 'stale';

    /** None of our generations matches the event. */
    case Unmatched = 'unmatched';

    /** A test event from Pixelforge's dashboard. */
    case Ping = 'ping';

    /** An event type that Pixelforge's docs do not describe. */
    case UnknownType = 'unknown_type';
}
