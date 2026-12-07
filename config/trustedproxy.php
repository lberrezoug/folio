<?php

/*
| Reverse proxies allowed to set X-Forwarded-* headers (read on every request by
| Illuminate\Http\Middleware\TrustProxies). Production: the Docker network of the reverse
| proxy, set by install.sh. Empty: no proxy is trusted (local development).
*/

$proxies = array_values(array_filter(array_map(
    trim(...),
    explode(',', (string) env('TRUSTED_PROXIES', '')),
)));

return [

    'proxies' => $proxies === [] ? null : $proxies,

];
