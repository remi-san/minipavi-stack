<?php
// Browser requests to MiniPaviAcc and EXTcall (not from the gateway) are routed here by
// Apache (see the services stage of the Dockerfile), so that the unmodified upstream
// services do not redirect them to the minipavi.fr emulator and gateway, which cannot
// reach this machine. Redirects to the local emulator, which loads the requested page
// through the local gateway, under the address the gateway reaches this container at.
// Your own services get EMULATOR_URL and GATEWAY_URL to do the same themselves.

$serviceUrl = 'http://'.(getenv('SERVICES_INTERNAL_HOST') ?: 'services').$_SERVER['REQUEST_URI'];
$gw = rtrim(getenv('GATEWAY_URL') ?: 'ws://localhost:8182/','/').'/?url='.urlencode($serviceUrl);
header('Location: '.(getenv('EMULATOR_URL') ?: 'http://localhost:8081/').'index.php?gw='.urlencode($gw));
