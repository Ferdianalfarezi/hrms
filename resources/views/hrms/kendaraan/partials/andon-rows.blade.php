{{--
    Baris tabel andon gerbang. Dipakai langsung di halaman andon (tanpa pembungkus),
    dan dari route kendaraan.andon.rows (dengan pembungkus #rows / #recent / #pager untuk refresh berkala).
--}}
@php($rowsOnly = request()->routeIs('kendaraan.andon.rows'))

@if ($rowsOnly)
<div id="recent">@include('hrms.kendaraan.partials.andon-recent')</div>
<div id="pager">{{ $dipakai->links() }}</div>
<table><tbody id="rows">
@endif
@forelse ($dipakai as $peminjaman)
    @php($diLuar = $peminjaman->jam_keluar_aktual !== null)
    @php($terlambat = $peminjaman->terlambat())
    <tr>
        <td>
            @if ($peminjaman->mobil)
                <b>{{ $peminjaman->mobil->no_polisi }}</b>
                <small>{{ $peminjaman->mobil->merek }} · {{ $peminjaman->mobil->pemilik?->nama }}</small>
            @else
                <span style="color: #9ca3af;">{{ __('Belum ada mobil') }}</span>
            @endif
        </td>
        <td class="kiri">{{ $peminjaman->peminjam?->nama }} <span class="dept">({{ $peminjaman->department?->name ?? '-' }})</span></td>
        <td style="white-space: nowrap;">{{ $peminjaman->no_telp }}</td>
        <td>{{ \Illuminate\Support\Str::limit($peminjaman->tujuan, 40) }}</td>
        <td>{{ $peminjaman->jam_keluar_rencana->format('d/m H:i') }}</td>
        <td>{{ $peminjaman->jam_kembali_rencana->format('d/m H:i') }}</td>
        <td>
            @if ($peminjaman->status === \App\Modules\Hrms\Models\PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN)
                <span @class(['st', 'st-menunggu', 'blink' => $terlambat])>{{ __('MENUNGGU MOBIL') }}</span>
            @elseif ($diLuar)
                <span @class(['st', 'st-delay blink' => $terlambat, 'st-luar' => ! $terlambat])>{{ $terlambat ? __('TERLAMBAT KEMBALI') : __('DI LUAR') }}</span>
            @else
                <span @class(['st', 'st-belum', 'blink' => $terlambat])>{{ __('BELUM KELUAR') }}</span>
            @endif
        </td>
    </tr>
@empty
    <tr><td colspan="7" class="empty">{{ $search !== '' ? __('Tidak ada kendaraan yang cocok dengan pencarian.') : __('Tidak ada peminjaman kendaraan yang berjalan.') }}</td></tr>
@endforelse
@if ($rowsOnly)
</tbody></table>
@endif
