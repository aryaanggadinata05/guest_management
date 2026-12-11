<div class="flex flex-col items-center justify-center p-4 space-y-4 text-center">
    <div class="p-2 bg-white rounded-lg shadow-sm border border-gray-200">
        {{-- Tampilkan SVG mentah langsung ke HTML --}}
        {!! $qrCodeSvg !!}
    </div>
    
    <div>
        @if(! empty($companionNote))
            <p class="text-xs font-semibold text-blue-600 dark:text-blue-400 mb-1">
                {{ $companionNote }}
            </p>
        @endif
        <p class="text-sm font-semibold text-gray-900 dark:text-white">
            Pengundang: <span class="text-primary-600">{{ $tenantName }}</span>
        </p>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
            Gunakan tombol <span class="font-bold">Download QR</span> di tabel jika ingin menyimpan gambar (.png) ke perangkat Anda.
        </p>
    </div>
</div>