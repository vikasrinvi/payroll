<?php

return [
    /*
     * Proxies in front of the app (tunnel, load balancer). Their X-Forwarded-* headers are
     * trusted, so links and CSS/JS use the visitor's https address instead of http.
     * "*" = any proxy (fine for a tunnel / single server behind one proxy);
     * on a server open to the internet without a proxy, leave it empty.
     */
    'proxies' => env('TRUSTED_PROXIES'),
];
