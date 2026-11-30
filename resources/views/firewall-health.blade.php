<x-filament-panels::page>
    <x-filament::section>
        <p>Open means the port answered from the panel. Closed or filtered means nothing listens there, or a firewall drops or refuses the connection.</p>
        <p style="margin-top: 8px">This check runs from the panel host, so it shows what the panel can reach, not what players on the internet can reach. When the panel and a node share a host or a private network, the connection never passes the firewall that faces the internet, and a port can show as open here while it is closed to everyone else. To be sure, test from a device outside your network.</p>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
