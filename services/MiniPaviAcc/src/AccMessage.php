<?php

namespace MiniPaviAcc;

use MiniPaviService\Message\Message;

/**
 * Messages MiniPaviAcc shows, defined in config/messages.xml (pages can redefine them)
 */
enum AccMessage: string implements Message {
    // On line 0 of the welcome page, for a connection by phone: {{remoteAddr}}
    case ConnectedFrom = 'connected.from';
    // Envoi without a code
    case CodeMissing = 'code.missing';
    // A code the directory doesn't have
    case UnknownService = 'service.unknown';
    // While connecting to a service
    case Connecting = 'service.connecting';
}
