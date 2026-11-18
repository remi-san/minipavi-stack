<?php
// Browser requests to MiniPaviAcc, EXTcall and your own services (not from the gateway)
// are routed here by Apache (see the services stage of the Dockerfile and
// local-services.sh), so that the unmodified upstream services do not redirect them to
// the minipavi.fr emulator and gateway, which cannot reach this machine, and your own
// services don't have to. Redirects to the local emulator, which loads the requested page
// through the local gateway, under the address the gateway reaches this container at.

$serviceUrl = 'http://'.(getenv('SERVICES_INTERNAL_HOST') ?: 'services').$_SERVER['REQUEST_URI'];
$gw = rtrim(getenv('GATEWAY_URL') ?: 'ws://localhost:8182/','/').'/?url='.urlencode($serviceUrl);
header('Location: '.(getenv('EMULATOR_URL') ?: 'http://localhost:8081/').'index.php?gw='.urlencode($gw));
