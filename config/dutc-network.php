<?php

// Set in Admin, Plugins, DUTC Network, Settings (written to .env). A part that is off is not shown and does nothing.
return [
    'gateways' => (bool) env('DUTC_NETWORK_GATEWAYS', true),      // Central Gateways and each server's Custom Domains
    'firewall' => (bool) env('DUTC_NETWORK_FIREWALL', true),      // Firewall Health
    'subdomains' => (bool) env('DUTC_NETWORK_SUBDOMAINS', true),  // Subdomains and Subdomain Records

    // Cloudflare API token with Zone Read and DNS Edit. The official Subdomains plugin's token is used until one is set here.
    'cloudflare_token' => env('DUTC_NETWORK_CLOUDFLARE_TOKEN') ?: env('SUBDOMAINS_CLOUDFLARE_TOKEN') ?: env('CLOUDFLARE_TOKEN'),
    'cloudflare_own_token' => env('DUTC_NETWORK_CLOUDFLARE_TOKEN'),

    // How many subdomains a server's users may add, unless Admin, Subdomains, Limits says otherwise for that server.
    'subdomain_limit' => (int) env('DUTC_NETWORK_SUBDOMAIN_LIMIT', 0),

    // Names nobody may take as a subdomain, separated by commas.
    'reserved_names' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('DUTC_NETWORK_RESERVED_NAMES', 'www,panel,node,billing,client,mail,ftp,api')))))),

    // Comments of DNS records made by an earlier version, so they are still updated and removed.
    // Several can be given, separated by "|".
    'legacy_record_comments' => array_values(array_filter(explode('|', (string) env('DUTC_LEGACY_RECORD_COMMENTS', '')))),
];
