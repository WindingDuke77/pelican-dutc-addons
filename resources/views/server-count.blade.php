<span class="slate-count">{{ $total }} {{ \Illuminate\Support\Str::plural('server', $total) }}</span>
{{-- Pelican keeps a server's status for 15 seconds only, so on a fresh visit $online misses running servers whose card
     has not asked yet. Once every server has its card on the page, the cards' own status is counted instead. --}}
<span class="slate-count slate-online"
      x-data="{
          online: {{ $online }},
          timer: null,
          init() { this.timer = setInterval(() => this.count(), 2000) },
          destroy() { clearInterval(this.timer) },
          count() {
              if (document.querySelectorAll('.slate-server:not(.slate-loading)').length === {{ $total }}) {
                  this.online = document.querySelectorAll('.slate-server.slate-online').length;
              }
          },
      }"><span class="slate-dot"><span></span></span><span x-text="online">{{ $online }}</span> online</span>
