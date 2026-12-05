{{-- The Domain tab: the records to add, the lights, and how the web server learns the name. --}}
@use('WindingDuke77\DutcStatus\Domains')
@php
    $page = $getRecord();
    $domain = $page->domain;
    $main = $page->isMain();
    $admin = filament()->getCurrentPanel()?->getId() === 'admin';
    $target = Domains::target();
    $records = [['CNAME', $domain, $target]];
    if (!$main) {
        $records[] = ['TXT', Domains::TXT . ".$domain", Domains::code($page)];
    }
    $addresses = array_map(fn (string $ip) => [str_contains($ip, ':') ? 'AAAA' : 'A', $domain, $ip], Domains::targetAddresses());
    $state = $page->domain_state ?? [];
    $lights = $main
        ? ['dns' => 'DNS found', 'cert' => 'Certificate ready', 'opens' => 'Page opens']
        : ['dns' => 'DNS found', 'proof' => 'Proven yours', 'cert' => 'Certificate ready', 'opens' => 'Page opens'];
    $proven = $page->verified_domain === $domain;
    $host = Domains::host();
    $news = $host['domains'][$domain] ?? null;
    $public = public_path();
    $socket = '/run/php/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '-fpm.sock';
    $toClipboard = fn (string $text) => 'window.navigator.clipboard.writeText(' . json_encode($text) . "); \$tooltip('Copied', { theme: \$store.theme, timeout: 2000 })";
    $servers = [
        'nginx' => "server {\n    listen 443 ssl;\n    listen [::]:443 ssl;\n    server_name $domain;\n    ssl_certificate /etc/letsencrypt/live/$domain/fullchain.pem;\n    ssl_certificate_key /etc/letsencrypt/live/$domain/privkey.pem;\n    root $public;\n\n    location / {\n        include fastcgi_params;\n        fastcgi_pass unix:$socket;\n        fastcgi_param SCRIPT_FILENAME \$document_root/index.php;\n        fastcgi_param SCRIPT_NAME /index.php;\n        fastcgi_param HTTPS on;\n        fastcgi_param DUTC_STATUS_SITE 1;\n    }\n}",
        'Caddy' => "$domain {\n    root * $public\n    rewrite * /index.php\n    php_fastcgi unix/$socket {\n        env DUTC_STATUS_SITE 1\n    }\n}",
        'Apache' => "<VirtualHost *:443>\n    ServerName $domain\n    DocumentRoot \"$public\"\n    FallbackResource /index.php\n    SetEnv DUTC_STATUS_SITE 1\n    SSLEngine on\n    SSLCertificateFile /etc/letsencrypt/live/$domain/fullchain.pem\n    SSLCertificateKeyFile /etc/letsencrypt/live/$domain/privkey.pem\n    <Directory \"$public\">\n        AllowOverride None\n        Require all granted\n    </Directory>\n</VirtualHost>",
    ];
@endphp
<div style="display: grid; gap: 1.25rem; font-size: .875rem; line-height: 1.5;">
    <div>
        <p style="font-weight: 600;">1. Add {{ $main ? 'this record' : 'these two records' }} where your domain's DNS is kept</p>
        <table style="width: 100%; margin-top: .5rem; border-collapse: collapse;">
            <thead><tr style="text-align: left; opacity: .7;"><th style="padding: .25rem .5rem;">Type</th><th style="padding: .25rem .5rem;">Name</th><th style="padding: .25rem .5rem;">Value</th></tr></thead>
            <tbody>
            @foreach ($records as [$type, $name, $value])
                <tr style="border-top: 1px solid rgb(128 128 128 / 25%);">
                    @foreach ([$type, $name, $value] as $cell)
                        <td style="padding: .4rem .5rem; font-family: ui-monospace, monospace; overflow-wrap: anywhere;">
                            {{ $cell }}
                            <x-filament::icon-button icon="tabler-copy" size="sm" color="gray" label="Copy" :x-on:click="$toClipboard($cell)" />
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        <p style="opacity: .75; margin-top: .4rem;">
            Some DNS sites add your domain to the name by themselves: then type only the part before it.
            @if (!$main)
                The TXT record proves the name is yours. Keep it: the panel looks again each day.
            @endif
            @if ($addresses)
                If your DNS does not allow a CNAME here (for a domain without a first part, such as example.com), add
                @foreach ($addresses as [$type, , $ip]) an {{ $type }} record with <code>{{ $ip }}</code>@if (!$loop->last) and @endif @endforeach instead.
            @endif
            @if ($main)
                With Cloudflare, the grey cloud (DNS only) is the simplest; the orange one works too once the page opens.
            @else
                With Cloudflare, use the grey cloud (DNS only).
            @endif
        </p>
    </div>

    <div>
        <p style="font-weight: 600;">2. Then press "I have added them"</p>
        <ul style="margin-top: .5rem; display: grid; gap: .35rem;">
            @foreach ($lights as $key => $label)
                @php([$ok, $text] = $state[$key] ?? [null, 'Not checked yet.'])
                <li style="display: flex; gap: .6rem; align-items: baseline;">
                    <span aria-hidden="true" style="flex: none; width: .7rem; height: .7rem; border-radius: 50%; background: {{ $ok === true ? '#16a34a' : ($ok === false ? '#dc2626' : '#9ca3af') }};"></span>
                    <span><strong>{{ $label }}:</strong> {{ $ok === true ? 'Yes.' : ($ok === false ? 'Not yet.' : '') }} {{ $text }}</span>
                </li>
            @endforeach
        </ul>
        @if (isset($state['at']))
            <p style="opacity: .75; margin-top: .4rem;">Checked {{ \Illuminate\Support\Carbon::createFromTimestamp($state['at'])->diffForHumans() }}.</p>
        @endif
    </div>

    @if (!$main)
        <div>
            <p style="font-weight: 600;">3. The certificate</p>
            <p style="margin-top: .25rem;">
                @if (!$proven)
                    Once the name is proven yours, the panel gets a certificate for it.
                @elseif ($news)
                    {{ Domains::HOST[$news['state']] ?? '' }}
                    @if ($admin && $news['note'] !== '') <br><span style="opacity: .75;">The helper says: {{ $news['note'] }}</span> @endif
                @elseif ($host)
                    The panel picks it up within a minute or two. Press "I have added them" again then.
                @else
                    The panel's admin adds the name to the web server.
                @endif
            </p>
        </div>
    @endif

    @if ($main || $admin)
        <details>
            <summary style="font-weight: 600; cursor: pointer;">{{ $main ? '3.' : '4.' }} If the web server does not know the name yet</summary>
            <p style="margin-top: .5rem;">
                @unless ($main) The helper does this by itself; see the add-on's settings. By hand: @endunless
                Get a certificate for it, for example with <code>sudo certbot certonly --nginx -d {{ $domain }}</code>, then give your web server one of these and reload it. The PHP address is a guess: use the same one as the panel's own file.
            </p>
            @foreach ($servers as $name => $text)
                <div style="margin-top: .75rem;">
                    <p style="display: flex; align-items: center; gap: .25rem;"><strong>{{ $name }}</strong>
                        <x-filament::icon-button icon="tabler-copy" size="sm" color="gray" label="Copy" :x-on:click="$toClipboard($text)" /></p>
                    <pre style="margin-top: .25rem; padding: .75rem; border-radius: .5rem; background: rgb(128 128 128 / 12%); overflow-x: auto; font-size: .8rem;">{{ $text }}</pre>
                </div>
            @endforeach
        </details>
    @endif
</div>
