<div class="space-y-3 text-sm">
    <div><span class="font-medium">UID:</span> {{ $uid }}</div>
    <div><span class="font-medium">Server:</span> {{ $server }}</div>
    @forelse ($credentials as $label => $value)
        <div>
            <span class="font-medium">{{ str($label)->replace('_', ' ')->title() }}:</span>
            <code class="select-all">{{ $value }}</code>
        </div>
    @empty
        <p class="text-gray-500">Tidak ada kredensial tersimpan.</p>
    @endforelse
</div>
