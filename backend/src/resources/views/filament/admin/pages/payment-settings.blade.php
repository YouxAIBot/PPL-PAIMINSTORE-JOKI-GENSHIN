<div>
<div class="paimin-page-head">
    <div>
        <h2>QRIS &amp; Rekening</h2>
        <p>Tujuan pembayaran yang dilihat pelanggan. Bukti bayarnya tetap diverifikasi admin.</p>
    </div>
</div>

<form wire:submit="save">
    {{ $this->form }}

    <div style="margin-top:16px;display:flex;justify-content:flex-end">
        <x-filament::button type="submit">Simpan</x-filament::button>
    </div>
</form>
</div>
