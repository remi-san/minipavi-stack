<?php

namespace Octoblue;

use MiniPaviService\Message\Message;

/**
 * Messages Octoblue shows, defined in config/messages.xml (pages can redefine them)
 */
enum OctoblueMessage: string implements Message {
    // Envoi on a menu without a number
    case ChoiceMissing = 'choice.missing';
    // A number the menu doesn't have
    case ChoiceUnknown = 'choice.unknown';
}
