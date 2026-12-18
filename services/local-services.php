<?php
// Services image, at startup: reads your own services from LOCAL_SERVICES_FILE (see
// config/local-services.example.xml), each running in its own Docker stack (or on the
// host), then
// - writes Apache's proxy from /<code>/ to each one's URL (LOCAL_SERVICES_CONF), so that
//   the gateway reaches it at http://services/<code>/, as MiniPaviAcc and EXTcall
// - lists them first in MiniPaviAcc's directory: PAVIACC_CONF is written from the
//   upstream one (PAVIACC_CONF_ORIGINAL), so that a restart doesn't list them twice
// Stops with a message on the first invalid entry.

declare(strict_types=1);

function fail(string $message): never
{
    fwrite(STDERR, getenv('LOCAL_SERVICES_FILE') . ": $message\n");
    exit(1);
}

/** @return list<array{code: string, description: string, url: string}> */
function readServices(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    libxml_use_internal_errors(true);
    $xml = simplexml_load_file($file);
    if ($xml === false) {
        fail(trim(libxml_get_errors()[0]->message ?? 'not XML'));
    }
    if ($xml->getName() !== 'services') {
        fail('the root element must be <services>');
    }
    $services = [];
    foreach ($xml->service as $service) {
        $code = trim((string) $service['code']);
        $description = trim((string) $service->description);
        $url = trim((string) $service->url);
        if (!preg_match('/^[A-Za-z0-9_-]{2,}$/', $code)) {
            fail("\"$code\" is not a code (2 or more letters, digits, _ and -)");
        }
        $upper = strtoupper($code);
        if (in_array($upper, ['MINIPAVIACC', 'EXTCALL'], true)) {
            fail("\"$code\" is MiniPavi's own");
        }
        if (isset($services[$upper])) {
            fail("\"$code\" is listed twice (codes are case-insensitive on the Minitel)");
        }
        if (mb_strlen($description) > 80) {
            fail("the description of \"$code\" is longer than 80 characters (2 lines of the directory)");
        }
        if (!preg_match('#^https?://[A-Za-z0-9._~:/@%+-]+$#', $url)) {
            fail("\"$url\" (\"$code\") is not an http:// or https:// URL without a query string");
        }
        $services[$upper] = ['code' => $code, 'description' => $description, 'url' => rtrim($url, '/') . '/'];
    }
    return array_values($services);
}

/** @param list<array{code: string, description: string, url: string}> $services */
function apacheConf(array $services): string
{
    $lines = ['RewriteEngine On'];
    foreach ($services as ['code' => $code, 'url' => $url]) {
        array_push(
            $lines,
            "# $code: $url",
            "RewriteRule ^/$code\$ /$code/ [R=301,L]",
            '# Browser requests (not from the gateway) opening a page open it in the local',
            '# emulator, except those asking for the service\'s HTML version (?web=true, or its',
            '# /web path), proxied to the service, as are the files its pages load (fonts,',
            '# stylesheets, images...: Sec-Fetch-Dest other than document)',
            'RewriteCond %{HTTP_USER_AGENT} !MiniPAVI',
            'RewriteCond %{HTTP:Sec-Fetch-Dest} ^(document)?$',
            'RewriteCond %{QUERY_STRING} !(^|&)web=true(&|$)',
            "RewriteCond %{REQUEST_URI} !^/$code/web(/|\$)",
            "RewriteRule ^/$code/ /browser-redirect.php [PT,L]",
            '# Resolved on every request, so that a restarted service is found again',
            "RewriteRule ^/$code/(.*)\$ $url\$1 [P,L,E=FORWARDED_PREFIX:/$code]",
            "ProxyPassReverse /$code/ $url",
        );
    }
    // The service sees its paths without /<code>: this tells it where it is served
    $lines[] = 'RequestHeader set X-Forwarded-Prefix "%{FORWARDED_PREFIX}e" env=FORWARDED_PREFIX';
    return implode("\n", $lines) . "\n";
}

/** @param list<array{code: string, description: string, url: string}> $services */
function paviaccConf(string $original, array $services, string $servicesUrl): string
{
    $dom = new DOMDocument();
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = true;
    if (!$dom->load($original)) {
        fwrite(STDERR, "$original: not XML\n");
        exit(1);
    }
    $directory = $dom->getElementsByTagName('annuaire')->item(0)
        ?? $dom->documentElement->appendChild($dom->createElement('annuaire'));
    $first = $directory->firstChild;
    foreach ($services as ['code' => $code, 'description' => $description]) {
        $entry = $dom->createElement('service');
        $entry->setAttribute('code', $code);
        $entry->appendChild($dom->createElement('infos'))->appendChild($dom->createTextNode($description));
        $entry->appendChild($dom->createElement('url'))->appendChild($dom->createTextNode("$servicesUrl$code/"));
        $directory->insertBefore($entry, $first);
    }
    return $dom->saveXML();
}

$services = readServices(getenv('LOCAL_SERVICES_FILE'));
file_put_contents(getenv('LOCAL_SERVICES_CONF'), apacheConf($services));
file_put_contents(getenv('PAVIACC_CONF'), paviaccConf(
    getenv('PAVIACC_CONF_ORIGINAL'),
    $services,
    'http://' . (getenv('SERVICES_INTERNAL_HOST') ?: 'services') . '/',
));
foreach ($services as ['code' => $code, 'url' => $url]) {
    fwrite(STDERR, "Proxying /$code/ to $url, listed in MiniPaviAcc's directory\n");
}
