<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proxies de confianza
    |--------------------------------------------------------------------------
    |
    | En el VPS la petición llega por Cloudflare Tunnel (cloudflared) y nginx
    | dentro de la red de Docker. Solo desde esas direcciones se aceptan los
    | encabezados X-Forwarded-* que indican HTTPS y la IP real del visitante.
    | Por defecto: la propia máquina y las redes privadas que usa Docker.
    | Usa '*' únicamente si el puerto del panel no está expuesto a internet.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'),

];
