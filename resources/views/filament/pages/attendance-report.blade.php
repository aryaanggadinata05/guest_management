<x-filament-panels::page>
    <style>
        .ar-card {
            border-radius: 1rem;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            color: #0f172a;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        html.dark .ar-card {
            border-color: #1e293b;
            background-color: #0f172a;
            color: #f8fafc;
        }
        .ar-header-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }
        .ar-btn-excel {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 1rem;
            border-radius: 0.65rem;
            background-color: #16a34a;
            color: #ffffff;
            font-size: 0.8125rem;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .ar-btn-excel:hover {
            background-color: #15803d;
        }
        .ar-btn-print {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 1rem;
            border-radius: 0.65rem;
            background-color: #f1f5f9;
            color: #1e293b;
            border: 1px solid #cbd5e1;
            font-size: 0.8125rem;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        html.dark .ar-btn-print {
            background-color: #1e293b;
            color: #f8fafc;
            border-color: #334155;
        }
        .ar-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
            gap: 0.75rem;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        .ar-label {
            display: block;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #475569;
            margin-bottom: 0.35rem;
        }
        html.dark .ar-label {
            color: #94a3b8;
        }
        .ar-input {
            width: 100%;
            border-radius: 0.55rem;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            color: #0f172a;
            padding: 0.48rem 0.65rem;
            font-size: 0.8125rem;
            font-weight: 600;
        }
        html.dark .ar-input {
            border-color: #334155;
            background-color: #1e293b;
            color: #f8fafc;
        }
        .ar-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.75rem;
            margin-bottom: 1rem;
        }
        .ar-kpi-card {
            padding: 0.9rem 1rem;
        }
        .ar-kpi-title {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
        }
        html.dark .ar-kpi-title {
            color: #94a3b8;
        }
        .ar-kpi-value {
            font-size: 1.5rem;
            font-weight: 800;
            margin-top: 0.25rem;
            color: #0f172a;
        }
        html.dark .ar-kpi-value {
            color: #f8fafc;
        }
        .ar-table-wrap {
            overflow-x: auto;
        }
        .ar-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }
        .ar-table th {
            text-align: left;
            padding: 0.7rem 0.8rem;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            background-color: #f8fafc;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        html.dark .ar-table th {
            background-color: #1e293b;
            color: #cbd5e1;
            border-bottom-color: #334155;
        }
        .ar-table td {
            padding: 0.7rem 0.8rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
        }
        html.dark .ar-table td {
            border-bottom-color: #1e293b;
        }
        .ar-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.15rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.68rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .ar-badge-primary {
            background-color: #dbeafe;
            color: #1e40af;
        }
        html.dark .ar-badge-primary {
            background-color: rgba(30, 64, 175, 0.35);
            color: #93c5fd;
        }
        .ar-badge-companion {
            background-color: #fef3c7;
            color: #92400e;
        }
        html.dark .ar-badge-companion {
            background-color: rgba(146, 64, 14, 0.35);
            color: #fcd34d;
        }
        .ar-badge-attended {
            background-color: #dcfce7;
            color: #166534;
        }
        html.dark .ar-badge-attended {
            background-color: rgba(22, 101, 52, 0.35);
            color: #86efac;
        }
        .ar-badge-pending {
            background-color: #f1f5f9;
            color: #475569;
        }
        html.dark .ar-badge-pending {
            background-color: #334155;
            color: #cbd5e1;
        }
        .ar-muted {
            font-size: 0.75rem;
            color: #64748b;
        }
        html.dark .ar-muted {
            color: #94a3b8;
        }
        @media print {
            .fi-sidebar,
            .fi-topbar,
            .fi-header,
            .ar-no-print {
                display: none !important;
            }
            .fi-main {
                padding: 0 !important;
                margin: 0 !important;
            }
            .ar-card {
                border: 1px solid #cbd5e1 !important;
                box-shadow: none !important;
                background-color: #ffffff !important;
                color: #000000 !important;
            }
            .ar-table th,
            .ar-table td {
                color: #000000 !important;
                border-color: #cbd5e1 !important;
            }
        }
    </style>

    <div class="ar-header-actions ar-no-print">
        <div class="ar-muted">
            Menampilkan <strong>{{ $this->guests->count() }}</strong> baris data tamu sesuai filter aktif.
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
            <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" class="ar-btn-excel">
                <span>Export Excel (.xlsx)</span>
            </button>
            <button type="button" onclick="window.print()" class="ar-btn-print">
                <span>Cetak / Print</span>
            </button>
        </div>
    </div>

    {{-- Filter Interaktif --}}
    <div class="ar-card ar-filter-grid ar-no-print">
        <div>
            <label for="ar-event" class="ar-label">Acara</label>
            <select id="ar-event" wire:model.live="eventId" class="ar-input">
                <option value="">Semua Acara</option>
                @foreach($this->events as $event)
                    <option value="{{ $event->id }}">{{ $event->name }} {{ $event->is_active ? '(Aktif)' : '(Arsip)' }}</option>
                @endforeach
            </select>
        </div>

        @if(auth()->user()?->role === 'admin')
            <div>
                <label for="ar-tenant" class="ar-label">Pengundang / Tenant</label>
                <select id="ar-tenant" wire:model.live="tenantId" class="ar-input">
                    <option value="">Semua Pengundang</option>
                    @foreach($this->tenants as $tenant)
                        <option value="{{ $tenant->id }}">{{ $tenant->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div>
            <label for="ar-table" class="ar-label">Meja</label>
            <select id="ar-table" wire:model.live="tableId" class="ar-input">
                <option value="">Semua Meja</option>
                @foreach($this->tables as $table)
                    <option value="{{ $table->id }}">{{ $table->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="ar-status" class="ar-label">Status Kehadiran</label>
            <select id="ar-status" wire:model.live="attendanceStatus" class="ar-input">
                <option value="all">Semua</option>
                <option value="attended">Sudah Hadir</option>
                <option value="unattended">Belum Hadir</option>
            </select>
        </div>

        <div>
            <label for="ar-type" class="ar-label">Jenis Tamu</label>
            <select id="ar-type" wire:model.live="guestType" class="ar-input">
                <option value="all">Semua Tamu</option>
                <option value="primary">Tamu Utama Saja</option>
                <option value="companion">Tamu Pendamping Saja</option>
            </select>
        </div>

        <div>
            <label for="ar-search" class="ar-label">Pencarian Cepat</label>
            <input id="ar-search" type="text" wire:model.live.debounce.300ms="search" placeholder="Nama, induk, atau no HP..." class="ar-input">
        </div>
    </div>

    {{-- KPI Summary Strip --}}
    @php($kpi = $this->kpiSummary)
    <div class="ar-kpi-grid">
        <div class="ar-card ar-kpi-card">
            <div class="ar-kpi-title">Total Undangan Utama</div>
            <div class="ar-kpi-value">{{ number_format($kpi['total_primary']) }}</div>
        </div>
        <div class="ar-card ar-kpi-card">
            <div class="ar-kpi-title">Total Tamu Pendamping</div>
            <div class="ar-kpi-value">{{ number_format($kpi['total_companion']) }}</div>
        </div>
        <div class="ar-card ar-kpi-card">
            <div class="ar-kpi-title">Total Pax Hadir</div>
            <div class="ar-kpi-value" style="color: #16a34a;">{{ number_format($kpi['total_pax_attended']) }}</div>
        </div>
        <div class="ar-card ar-kpi-card">
            <div class="ar-kpi-title">Total Pax Belum Hadir</div>
            <div class="ar-kpi-value" style="color: #d97706;">{{ number_format($kpi['total_pax_pending']) }}</div>
        </div>
    </div>

    {{-- Tabel Web View --}}
    <div class="ar-card ar-table-wrap">
        <table class="ar-table">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Tamu</th>
                    <th>Keterangan / Relasi Pendamping</th>
                    <th>No. Handphone</th>
                    <th>Jenis Kelamin</th>
                    <th>Pengundang (Tenant)</th>
                    <th>Meja</th>
                    <th>Status &amp; Waktu Check-In</th>
                    <th>Hadir (Dewasa / Anak)</th>
                    <th>Petugas Scanner</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->guests as $index => $guest)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>
                            <div style="font-weight: 700;">{{ $guest->name }}</div>
                            <div style="margin-top: 0.25rem;">
                                @if($guest->isCompanion())
                                    <span class="ar-badge ar-badge-companion">Pendamping</span>
                                @else
                                    <span class="ar-badge ar-badge-primary">Utama</span>
                                @endif
                            </div>
                        </td>
                        <td>{{ $guest->getReportDescription() }}</td>
                        <td>{{ $guest->phone ?: '-' }}</td>
                        <td>{{ $guest->getGenderLabel() }}</td>
                        <td>{{ $guest->tenant?->name ?? 'Tanpa Pengundang' }}</td>
                        <td>{{ $guest->table?->name ?? '-' }}</td>
                        <td>
                            @if($guest->is_attended)
                                <span class="ar-badge ar-badge-attended">Hadir</span>
                                <div class="ar-muted" style="margin-top: 0.25rem;">
                                    {{ $guest->attendance?->scanned_at ? \Carbon\Carbon::parse($guest->attendance->scanned_at)->format('d M Y, H:i:s') : '-' }}
                                </div>
                            @else
                                <span class="ar-badge ar-badge-pending">Belum Hadir</span>
                            @endif
                        </td>
                        <td>
                            @if($guest->is_attended && $guest->attendance)
                                <strong>{{ (int) $guest->attendance->adult_count }}</strong> Dewasa /
                                <strong>{{ (int) $guest->attendance->child_count }}</strong> Anak
                            @else
                                <span class="ar-muted">0 Dewasa / 0 Anak</span>
                            @endif
                        </td>
                        <td>{{ $guest->attendance?->scanner?->name ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" style="text-align: center; padding: 2rem;" class="ar-muted">
                            Tidak ada data tamu yang sesuai dengan filter saat ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
