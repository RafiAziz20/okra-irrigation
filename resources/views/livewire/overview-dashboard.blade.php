<div wire:poll.5s="refreshDashboardData" class="space-y-6">
    {{-- Header & Status Koneksi Wi-Fi / MQTT --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl md:text-2xl font-bold text-slate-900">
                    Dashboard Irigasi Presisi Okra
                </h1>
                <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-800">
                    Node: {{ $deviceId }}
                </span>
            </div>
            <p class="text-sm text-slate-600 mt-1">
                {{ $locationLabel }} &bull; Pembaruan terakhir: <span class="font-medium text-slate-800">{{ $lastUpdate }}</span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold {{ $nodeOnline ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                <span class="w-2 h-2 rounded-full {{ $nodeOnline ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                Wi-Fi: {{ $nodeOnline ? 'Terhubung' : 'Terputus' }}
            </span>

            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold {{ $mqttConnected ? 'bg-sky-50 text-sky-700 border border-sky-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                <span class="w-2 h-2 rounded-full {{ $mqttConnected ? 'bg-sky-500' : 'bg-amber-500' }}"></span>
                MQTT: {{ $mqttConnected ? 'Terhubung' : 'Terputus' }}
            </span>

            <span class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                Update: {{ $lastSeenHuman }}
            </span>

            <button
                type="button"
                wire:click="refreshDashboardData"
                class="inline-flex items-center px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white hover:bg-slate-800 transition cursor-pointer"
            >
                Refresh Data
            </button>
        </div>
    </div>

    {{-- Banner Peringatan Jika ESP32 Sedang Bukan Mode AUTO --}}
    @if ($nodeOnline && $controlMode !== 'AUTO')
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <strong>Perhatian:</strong> Mode ESP32 saat ini <strong>{{ $rawMode }}</strong>
            (bisa berarti sedang di menu <em>MANUAL</em>, <em>MENU_UTAMA</em>, atau <em>MENU_CEK</em> pada LCD).
            Inferensi Fuzzy Mamdani &amp; daftar rule aktif sedang dijeda sampai alat kembali ke mode <strong>AUTO</strong>.
        </div>
    @endif

    {{-- 4 Kartu Sensor Utama --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- Kelembapan Tanah & Tombol Drill-down M1 - M4 --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kelembapan Tanah</div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-3xl font-bold text-slate-900">
                    {{ $soilMoisture !== null ? number_format($soilMoisture, 1) . '%' : '-' }}
                </span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-blue-50 text-blue-700">{{ $moistureLabel }}</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-1.5 text-[11px] text-slate-600">
                @foreach ($zones as $zId => $z)
                    <button
                        type="button"
                        wire:click="selectZone({{ $zId }})"
                        class="px-2 py-1 rounded border flex items-center justify-between cursor-pointer transition {{ $z['ok'] === false ? 'bg-rose-50 border-rose-200 text-rose-700' : ($z['valve'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-slate-50 border-slate-200 hover:bg-slate-100') }}"
                    >
                        <span>M{{ $zId }}:</span>
                        <strong class="{{ $z['ok'] === false ? 'text-rose-700' : 'text-slate-800' }}">
                            @if ($z['ok'] === false)
                                ERR
                            @elseif ($z['lembab'] !== null)
                                {{ number_format($z['lembab'], 1) }}%
                            @else
                                -
                            @endif
                        </strong>
                    </button>
                @endforeach
            </div>
            <p class="text-[11px] text-slate-500 mt-2">Klik M1–M4 untuk detail rule Fuzzy &amp; nilai &alpha;</p>
        </div>

        {{-- Radiasi / Intensitas Cahaya --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Intensitas Cahaya</div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-3xl font-bold {{ $bh1750Ok === false ? 'text-rose-700' : 'text-slate-900' }}">
                    @if ($bh1750Ok === false)
                        ERR
                    @elseif ($lightIntensity !== null)
                        {{ number_format($lightIntensity, 1) }} <span class="text-base font-semibold text-slate-500">W/m²</span>
                    @else
                        -
                    @endif
                </span>
                @if ($bh1750Ok !== false)
                    <span class="text-xs font-medium px-2 py-0.5 rounded bg-amber-50 text-amber-700">{{ $lightLabel }}</span>
                @endif
            </div>
            @if ($bh1750Ok === false)
                <p class="text-xs text-rose-700 mt-2">Sensor BH1750 gagal terbaca (Fuzzy anggap 0 W/m² / Mendung)</p>
            @elseif ($estLightLux !== null)
                <p class="text-xs text-slate-500 mt-2" title="Estimasi balik dari W/m² × 120">
                    Est. ~{{ number_format($estLightLux) }} lux &bull; <span style="white-space: nowrap;">Fuzzy 0–1000 W/m²</span>
                </p>
            @else
                <p class="text-xs text-slate-500 mt-2">Sensor BH1750 &bull; <span style="white-space: nowrap;">Fuzzy 0–1000 W/m²</span></p>
            @endif
        </div>

        {{-- pH Tanah --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">pH Tanah</div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-3xl font-bold {{ $phOk === false ? 'text-rose-700' : 'text-slate-900' }}">
                    @if ($phOk === false)
                        ERR
                    @elseif ($soilPh !== null)
                        {{ number_format($soilPh, 1) }}
                    @else
                        -
                    @endif
                </span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">Acuan Okra 6.0–6.8</span>
            </div>
            <p class="text-xs {{ $phOk === false ? 'text-rose-700' : 'text-slate-500' }} mt-2">
                {{ $phOk === false ? 'Sensor pH RS485 tidak merespons' : 'Skala pH 0–14 • Monitoring media tanam' }}
            </p>
        </div>

        {{-- Flowmeter & Akumulasi Air Delta Harian --}}
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Debit &amp; Air Hari Ini</div>
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span class="text-3xl font-bold text-slate-900">{{ number_format($totalVolumeTodayL, 2) }} L</span>
                <span class="text-xs font-medium px-2 py-0.5 rounded bg-cyan-50 text-cyan-700">{{ number_format($flowRateLpm, 2) }} L/mnt</span>
            </div>
            <p class="text-xs text-slate-500 mt-2">Akumulasi delta harian (reset 00:00 WIB)</p>
        </div>
    </div>

    {{-- Panel Fuzzy Mamdani & Status Aktuator --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-slate-900">Inferensi Logika Fuzzy Mamdani</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700">
                        PWM Utama: {{ $fuzzyOutput !== null ? number_format($fuzzyOutput, 0) . ' / 255 (' . $fuzzyOutputLabel . ')' : '-' }}
                    </span>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500">Linguistik Kelembapan (Rata-rata)</div>
                    <div class="font-semibold text-slate-800 mt-0.5">{{ $moistureLabel }}</div>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500">Linguistik Cahaya</div>
                    <div class="font-semibold mt-0.5 {{ $bh1750Ok === false ? 'text-rose-700' : 'text-slate-800' }}">{{ $lightLabel }}</div>
                </div>
            </div>
            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-sm">
                <div class="text-xs text-slate-500">Rule Dominan Aktif per Zona (Z1–Z4)</div>
                <div class="font-mono text-xs sm:text-sm font-semibold text-slate-900 mt-0.5">{{ $activeRule }}</div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold text-slate-900">Status Aktuator &amp; Failsafe</h2>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-800">
                    Mode: {{ $controlMode }}@if ($rawMode !== '-' && $rawMode !== $controlMode) ({{ $rawMode }})@endif
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                <div class="p-3 rounded-lg border {{ $pumpOn ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200' }}">
                    <div class="text-xs text-slate-500">Pompa Air</div>
                    <div class="font-bold mt-0.5 {{ $pumpOn ? 'text-emerald-700' : 'text-slate-700' }}">
                        {{ $pumpOn ? 'MENYALA' : 'MATI' }}
                    </div>
                </div>
                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                    <div class="text-xs text-slate-500">PWM Pompa Utama</div>
                    <div class="font-bold text-slate-900 mt-0.5">{{ $pumpPwm }} / 255</div>
                </div>
                <div class="p-3 rounded-lg border {{ $failsafeState === 'OK' ? 'bg-emerald-50 border-emerald-200' : ($failsafeState === 'SENSOR ERR' ? 'bg-amber-50 border-amber-200' : 'bg-rose-50 border-rose-200') }}">
                    <div class="text-xs text-slate-500">Failsafe (Timeout/Sensor)</div>
                    <div class="font-bold mt-0.5 text-xs {{ $failsafeState === 'OK' ? 'text-emerald-700' : ($failsafeState === 'SENSOR ERR' ? 'text-amber-800' : 'text-rose-700') }}">
                        {{ $failsafeState }}
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                @foreach ($zones as $zId => $z)
                    <button
                        type="button"
                        wire:click="selectZone({{ $zId }})"
                        class="p-2.5 rounded-lg border text-left cursor-pointer transition {{ $z['valve'] ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200 hover:bg-slate-100' }}"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-700">Valve V{{ $zId }}</span>
                            <span class="w-2 h-2 rounded-full {{ $z['valve'] ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                        </div>
                        <div class="font-bold mt-1 {{ $z['valve'] ? 'text-emerald-700' : 'text-slate-700' }}">
                            {{ $z['valve'] ? 'TERBUKA' : 'TERTUTUP' }}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-0.5">PWM: {{ $z['pwm'] }}</div>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Panel Kontrol Perangkat (Revisi 4: smartirrigation/projek01/cmd) --}}
    @php
        $manualEnabled = $nodeOnline && $controlMode !== 'AUTO';
        $pumpConfirmMsg = $anyValveOpen
            ? 'Nyalakan pompa utama pada PWM penuh (255/255)?'
            : 'PERINGATAN: Semua valve V1-V4 masih TERTUTUP! Menyalakan pompa berisiko membebani pompa (dead-head). Lanjutkan menyalakan pompa?';
    @endphp
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Kontrol Perangkat (ESP32)</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Antrean perintah dikirim <code>bridge.py</code> ke <code class="font-mono">smartirrigation/projek01/cmd</code> (tanpa PIN &bull; konfirmasi klik aktif)
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if (!$nodeOnline)
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                        Node Offline (Kontrol Terkunci)
                    </span>
                @elseif ($controlMode === 'AUTO')
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        Online &bull; Mode AUTO (Manual Terkunci)
                    </span>
                @else
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                        Online &bull; Mode MANUAL (Siap Kontrol)
                    </span>
                @endif
            </div>
        </div>

        @if ($controlFeedback)
            <div class="flex items-start justify-between gap-3 rounded-lg border px-3.5 py-2.5 text-xs {{ $controlFeedbackType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : ($controlFeedbackType === 'error' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-sky-50 border-sky-200 text-sky-800') }}">
                <span>{{ $controlFeedback }}</span>
                <button
                    type="button"
                    wire:click="clearControlFeedback"
                    class="font-bold px-1 cursor-pointer"
                    aria-label="Tutup pesan"
                >&times;</button>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Mode Sistem &amp; Flowmeter</div>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        wire:click="sendModeAuto"
                        wire:loading.attr="disabled"
                        @if (!$nodeOnline) disabled @endif
                        class="px-3.5 py-2 rounded-lg text-xs font-semibold border transition cursor-pointer"
                        style="{{ $controlMode === 'AUTO' ? 'background:#4f46e5; color:#ffffff; border-color:#4f46e5;' : 'background:#ffffff; color:#334155; border-color:#cbd5e1;' }} {{ !$nodeOnline ? 'opacity:0.5; cursor:not-allowed;' : '' }}"
                    >
                        Mode AUTO (Fuzzy)
                    </button>

                    <button
                        type="button"
                        wire:click="sendModeManual"
                        wire:confirm="Pindah ke MODE MANUAL? ESP32 akan mematikan sementara pompa & seluruh valve (matikanSemuaAktuator)."
                        wire:loading.attr="disabled"
                        @if (!$nodeOnline) disabled @endif
                        class="px-3.5 py-2 rounded-lg text-xs font-semibold border transition cursor-pointer"
                        style="{{ $controlMode !== 'AUTO' ? 'background:#d97706; color:#ffffff; border-color:#d97706;' : 'background:#ffffff; color:#334155; border-color:#cbd5e1;' }} {{ !$nodeOnline ? 'opacity:0.5; cursor:not-allowed;' : '' }}"
                    >
                        Mode MANUAL
                    </button>

                    <button
                        type="button"
                        wire:click="sendResetFlow"
                        wire:confirm="Reset penghitung total_liter di ESP32 ke 0.00 L? Akumulasi air harian yang sudah tercatat di database hari ini tetap tersimpan."
                        wire:loading.attr="disabled"
                        @if (!$nodeOnline) disabled @endif
                        class="px-3.5 py-2 rounded-lg text-xs font-semibold border bg-rose-50 text-rose-700 border-rose-200 transition cursor-pointer"
                        style="{{ !$nodeOnline ? 'opacity:0.5; cursor:not-allowed;' : '' }}"
                    >
                        Reset Flow (0 L)
                    </button>
                </div>
                <p class="text-[11px] text-slate-500">
                    Tombol kontrol aktif saat node online. Pindah ke <strong>Mode MANUAL</strong> untuk membuka kontrol pompa &amp; valve.
                </p>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pompa Utama (SET_POMPA)</span>
                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded {{ $pumpOn ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                        Status: {{ $pumpOn ? 'MENYALA' : 'MATI' }}
                    </span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        wire:click="sendPump(true)"
                        wire:confirm="{{ $pumpConfirmMsg }}"
                        wire:loading.attr="disabled"
                        @if (!$manualEnabled) disabled @endif
                        class="px-4 py-2 rounded-lg text-xs font-semibold border transition cursor-pointer"
                        style="background:#059669; color:#ffffff; border-color:#059669; {{ !$manualEnabled ? 'opacity:0.45; cursor:not-allowed;' : '' }}"
                    >
                        Pompa ON (PWM 255)
                    </button>

                    <button
                        type="button"
                        wire:click="sendPump(false)"
                        wire:loading.attr="disabled"
                        @if (!$manualEnabled) disabled @endif
                        class="px-4 py-2 rounded-lg text-xs font-semibold border transition cursor-pointer"
                        style="background:#dc2626; color:#ffffff; border-color:#dc2626; {{ !$manualEnabled ? 'opacity:0.45; cursor:not-allowed;' : '' }}"
                    >
                        Pompa OFF (PWM 0)
                    </button>
                </div>
                <p class="text-[11px] text-slate-500">
                    Hanya aktif di mode <strong>MANUAL</strong>. Firmware mematok PWM manual ke 0 atau 255.
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
            @foreach ($zones as $zId => $z)
                @php
                    $zoneIrrigating = $z['valve'] && $pumpOn;
                @endphp
                <div class="p-3.5 rounded-xl border {{ $z['valve'] ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200' }} space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-bold text-slate-900">Zona {{ $zId }}</span>
                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded {{ $z['ok'] === false ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-white text-slate-700 border border-slate-200' }}">
                            @if ($z['ok'] === false)
                                M{{ $zId }}: ERR
                            @elseif ($z['lembab'] !== null)
                                M{{ $zId }}: {{ number_format($z['lembab'], 1) }}%
                            @else
                                M{{ $zId }}: -
                            @endif
                        </span>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <button
                            type="button"
                            wire:click="sendZoneIrrigation({{ $zId }}, {{ $zoneIrrigating ? 'false' : 'true' }})"
                            wire:loading.attr="disabled"
                            @if (!$manualEnabled) disabled @endif
                            class="w-full px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer"
                            style="{{ $zoneIrrigating ? 'background:#dc2626; color:#ffffff; border-color:#dc2626;' : 'background:#059669; color:#ffffff; border-color:#059669;' }} {{ !$manualEnabled ? 'opacity:0.45; cursor:not-allowed;' : '' }}"
                            title="IRIGASI_ZONA: menyalakan/mematikan valve V{{ $zId }} + pompa utama bersamaan"
                        >
                            {{ $zoneIrrigating ? "Stop Irigasi Z{$zId}" : "Siram Z{$zId} (V{$zId}+Pompa)" }}
                        </button>

                        <button
                            type="button"
                            wire:click="sendValve({{ $zId }}, {{ $z['valve'] ? 'false' : 'true' }})"
                            wire:loading.attr="disabled"
                            @if (!$manualEnabled) disabled @endif
                            class="w-full px-3 py-1.5 rounded-lg text-xs font-semibold border bg-white text-slate-700 border-slate-200 transition cursor-pointer"
                            style="{{ !$manualEnabled ? 'opacity:0.45; cursor:not-allowed;' : '' }}"
                            title="SET_VALVE: membuka/menutup solenoid V{{ $zId }} saja"
                        >
                            {{ $z['valve'] ? "Tutup Valve V{$zId}" : "Buka Valve V{$zId} saja" }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="border border-slate-200 rounded-lg overflow-hidden">
            <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">5 Perintah Kontrol Terakhir</span>
                <span class="text-[11px] text-slate-500">Status <strong>sent</strong> = terkirim ke HiveMQ</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Waktu</th>
                            <th class="px-3 py-2">Perintah</th>
                            <th class="px-3 py-2">Target / Aksi</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($recentCommands as $c)
                            <tr>
                                <td class="px-3 py-2 font-mono text-slate-700">{{ $c['time'] }}</td>
                                <td class="px-3 py-2 font-mono font-semibold text-slate-900">{{ $c['cmd'] }}</td>
                                <td class="px-3 py-2 text-slate-700">{{ $c['detail'] }}</td>
                                <td class="px-3 py-2">
                                    <span class="px-2 py-0.5 rounded font-semibold {{ $c['status'] === 'sent' ? 'bg-emerald-100 text-emerald-800' : ($c['status'] === 'failed' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-100 text-amber-800') }}">
                                        {{ $c['status'] }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-slate-500">{{ $c['note'] !== '' ? $c['note'] : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-4 text-center text-slate-500">
                                    Belum ada perintah kontrol yang dikirim dari dashboard.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Panel Analitik Prediksi Machine Learning (Revisi 5: Residual Learning per Zona) --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Analitik Prediksi Machine Learning</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Prediksi penurunan kelembapan tanah &amp; estimasi waktu menuju ambang kering (&le; {{ $latestPrediction ? number_format($latestPrediction['dry_threshold_pct'], 0) : '45' }}%) per zona M1–M4 untuk <span class="font-medium text-slate-700">{{ $deviceId }}</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                    Horizon {{ $latestPrediction ? $latestPrediction['horizon_minutes'] : 60 }} mnt &bull; Ambang Kering &le; {{ $latestPrediction ? number_format($latestPrediction['dry_threshold_pct'], 0) : '45' }}%
                </span>
                @if ($latestPrediction)
                    @php
                        $mlStatus = $latestPrediction['status'];
                        $mlBadgeClass = $mlStatus === 'ready'
                            ? 'bg-emerald-100 text-emerald-800'
                            : ($mlStatus === 'stale_data' || $mlStatus === 'sensor_err'
                                ? 'bg-rose-50 text-rose-700 border border-rose-200'
                                : 'bg-amber-100 text-amber-800');
                    @endphp
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $mlBadgeClass }}">
                        Status ML: {{ $mlStatus }}
                    </span>
                @endif
            </div>
        </div>

        @if ($latestPrediction)
            @if ($latestPrediction['status_note'] !== '')
                <div class="rounded-lg border px-3.5 py-2.5 text-xs {{ $latestPrediction['status'] === 'ready' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : ($latestPrediction['status'] === 'stale_data' || $latestPrediction['status'] === 'sensor_err' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-amber-50 border-amber-200 text-amber-800') }}">
                    {{ $latestPrediction['status_note'] }}
                    <span class="text-slate-600"> &bull; Update: <strong>{{ $latestPrediction['predicted_at'] }} WIB</strong></span>
                    @if ($latestPrediction['status'] === 'ready')
                        <span class="text-slate-600"> &bull; Target: <strong>{{ $latestPrediction['target_time'] }} WIB</strong></span>
                    @endif
                </div>
            @endif

            {{-- Grid 4 Kartu Prediksi / Progres Zona M1 - M4 --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                @foreach ($latestPrediction['zones'] as $mz)
                    @if ($mz['status'] === 'ready')
                        @php
                            $dropVal = $mz['drop_pct'] ?? 0.0;
                            $dropPositive = $dropVal >= 0.05;
                            $etaAlert = $mz['eta_status'] === 'already_dry';
                        @endphp
                        <div class="p-4 rounded-xl bg-slate-50 border {{ $etaAlert ? 'border-rose-200 bg-rose-50' : 'border-slate-200' }} space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-indigo-700">Zona M{{ $mz['id'] }}</span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded {{ $dropPositive ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                    &Delta; {{ $dropVal > 0 ? '-' : ($dropVal < 0 ? '+' : '') }}{{ number_format(abs($dropVal), 2) }}%
                                </span>
                            </div>
                            <div>
                                <div class="text-[11px] text-slate-500">
                                    Saat ini {{ $mz['current_moisture'] !== null ? number_format($mz['current_moisture'], 1) . '%' : '-' }} &rarr; Proyeksi +{{ $latestPrediction['horizon_minutes'] }} mnt
                                </div>
                                <div class="text-2xl font-bold text-slate-900 mt-0.5">
                                    {{ $mz['predicted_moisture'] !== null ? number_format($mz['predicted_moisture'], 1) . '%' : '-' }}
                                </div>
                            </div>
                            <div class="p-2 rounded-lg border {{ $etaAlert ? 'bg-white border-rose-200 text-rose-700' : 'bg-white border-slate-200 text-slate-700' }} text-xs">
                                <div class="text-[10px] uppercase tracking-wider text-slate-500">Estimasi ke &le; {{ number_format($latestPrediction['dry_threshold_pct'], 0) }}%</div>
                                <div class="font-bold mt-0.5">{{ $mz['eta_label'] }}</div>
                            </div>
                            <div class="pt-2 border-t border-slate-200 flex flex-wrap items-center justify-between gap-1 text-[10px] text-slate-500">
                                <span>
                                    MAE: <strong class="text-slate-700">{{ $mz['mae'] !== null ? number_format($mz['mae'], 2) : '-' }}</strong>
                                    (base {{ $mz['baseline_zero_mae'] !== null ? number_format($mz['baseline_zero_mae'], 2) : '-' }})
                                </span>
                                <span>R&sup2;: <strong class="text-slate-700">{{ $mz['r2'] !== null ? number_format($mz['r2'], 2) : '-' }}</strong></span>
                            </div>
                            @if ($mz['lag_fallback'])
                                <div class="text-[10px] text-amber-800">Riwayat &lt; 30 mnt (lag sementara)</div>
                            @endif
                        </div>
                    @elseif ($mz['status'] === 'sensor_err')
                        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wider text-rose-700">Zona M{{ $mz['id'] }}</span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-white text-rose-700 border border-rose-200">ERR</span>
                            </div>
                            <div class="text-sm font-bold text-rose-700">Sensor tidak valid</div>
                            <p class="text-[11px] text-rose-700">Prediksi zona ini dilewati sementara tanpa memengaruhi zona lain.</p>
                        </div>
                    @else
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Zona M{{ $mz['id'] }}</span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-slate-200 text-slate-700">
                                    {{ $mz['status'] === 'stale_data' ? 'Offline' : 'Latih Data' }}
                                </span>
                            </div>
                            <div class="text-xs text-slate-600">
                                Saat ini: <strong class="text-slate-900">{{ $mz['current_moisture'] !== null ? number_format($mz['current_moisture'], 1) . '%' : '-' }}</strong>
                            </div>
                            <div class="space-y-1">
                                <div class="flex items-center justify-between text-[11px] text-slate-600">
                                    <span>Progres jendela 5-mnt</span>
                                    <strong class="text-slate-800">{{ $mz['ready_windows'] }} / {{ $mz['min_required'] }}</strong>
                                </div>
                                <div style="width:100%; height:6px; background:#e2e8f0; border-radius:9999px; overflow:hidden;">
                                    <div style="width:{{ max(0, min(100, $mz['pct'])) }}%; height:100%; background:{{ $mz['model_ready'] ? '#059669' : '#4f46e5' }};"></div>
                                </div>
                                <div class="text-[10px] text-slate-500">
                                    Alami: {{ $mz['natural_windows'] }} &bull; Irigasi: {{ $mz['irrigated_windows'] }}
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>

            {{-- Ringkasan Model & Metodologi --}}
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2 text-xs text-slate-600">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span>Model: <strong class="font-mono text-slate-800">{{ $latestPrediction['model_version'] }}</strong></span>
                    <span>Metode: <strong class="text-slate-800">Residual Learning (skenario tanpa siram)</strong></span>
                    <span>Zona Terlatih: <strong class="text-slate-800">{{ $latestPrediction['zones_trained'] }}/4</strong></span>
                    @if ($latestPrediction['avg_mae'] !== null)
                        <span>Rata-rata MAE: <strong class="text-slate-800">{{ $latestPrediction['avg_mae'] }}%</strong> (baseline zero-drop {{ $latestPrediction['avg_baseline_zero_mae'] ?? '-' }}%)</span>
                    @endif
                    @if ($latestPrediction['avg_r2'] !== null)
                        <span>R&sup2;: <strong class="text-slate-800">{{ $latestPrediction['avg_r2'] }}</strong></span>
                    @endif
                </div>
                <div class="text-[11px] text-slate-500">
                    Total log: {{ number_format($latestPrediction['total_telemetry_rows']) }} baris
                    @if ($latestPrediction['last_trained_at'] !== '')
                        &bull; Latih terakhir: {{ $latestPrediction['last_trained_at'] }} WIB
                    @endif
                </div>
            </div>
        @else
            <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 text-sm text-slate-600">
                Model prediksi penurunan kelembapan tanah per zona (horizon <strong>60 mnt</strong>, ambang kering <strong>&le; 45%</strong>) siap dijalankan dan sedang menunggu data historis dari ESP32
                (belum ada baris di tabel <code class="text-xs font-mono">ml_predictions</code>).
            </div>
        @endif
    </div>

    {{-- Tabel Riwayat Penyiraman --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-bold text-slate-900">Riwayat Penyiraman Terbaru</h2>
            <span class="text-xs text-slate-500">10 catatan terakhir (WIB)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Mode</th>
                        <th class="px-4 py-3">Kelembapan Awal</th>
                        <th class="px-4 py-3">Cahaya Awal</th>
                        <th class="px-4 py-3">Durasi</th>
                        <th class="px-4 py-3">Volume</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($recentIrrigations as $row)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ $row['time'] }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 text-xs font-semibold rounded {{ $row['mode'] === 'AUTO' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $row['mode'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['moisture'] }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['light'] }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $row['duration'] }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $row['volume'] }}</td>
                            <td class="px-4 py-3 text-emerald-700 font-medium">{{ $row['status'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-slate-500">
                                Belum ada data riwayat penyiraman di database.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal Drill-down Zona (M1–M4, V1–V4, PWM, Matriks Fuzzy 3×3 & Nilai Alpha) --}}
    @if ($selectedZoneId !== null && isset($zones[$selectedZoneId]))
        @php
            $sel = $zones[$selectedZoneId];
            $alphaMap = [];
            foreach ($sel['rules'] as $rItem) {
                $alphaMap[(int) $rItem['r']] = (float) $rItem['a'];
            }
            $matrixRows = [
                ['label' => 'Mendung (0–300 W/m²)', 'cells' => [1, 2, 3]],
                ['label' => 'Cerah (200–700 W/m²)', 'cells' => [4, 5, 6]],
                ['label' => 'Terik (600–1000 W/m²)', 'cells' => [7, 8, 9]],
            ];
        @endphp
        <div
            wire:click.self="closeZoneModal"
            style="position: fixed; inset: 0; z-index: 50; background: rgba(15, 23, 42, 0.55); display: flex; align-items: center; justify-content: center; padding: 1rem;"
        >
            <div
                class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-4"
                style="width: 100%; max-width: 44rem; max-height: 90vh; overflow-y: auto;"
            >
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">
                            Detail Zona M{{ $sel['id'] }} &bull; Solenoid Valve V{{ $sel['id'] }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Inferensi Mamdani 3&times;3 per zona (sinkron real-time tiap 5 dtk)
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeZoneModal"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                        <div class="text-xs text-slate-500">Kelembapan M{{ $sel['id'] }}</div>
                        <div class="font-bold mt-0.5 {{ $sel['ok'] === false ? 'text-rose-700' : 'text-slate-900' }}">
                            {{ $sel['ok'] === false ? 'ERR' : ($sel['lembab'] !== null ? number_format($sel['lembab'], 1) . '%' : '-') }}
                        </div>
                        @if ($sel['ok'] === false)
                            <div class="text-[11px] text-rose-700">Sensor tidak valid</div>
                        @else
                            <div class="text-[11px] text-slate-500">{{ $sel['label'] }}</div>
                        @endif
                    </div>
                    <div class="p-3 rounded-lg border {{ $sel['ok'] === true ? 'bg-emerald-50 border-emerald-200' : ($sel['ok'] === false ? 'bg-rose-50 border-rose-200' : 'bg-slate-50 border-slate-200') }}">
                        <div class="text-xs text-slate-500">Sensor Tanah</div>
                        <div class="font-bold mt-0.5 {{ $sel['ok'] === true ? 'text-emerald-700' : ($sel['ok'] === false ? 'text-rose-700' : 'text-slate-700') }}">
                            {{ $sel['ok'] === true ? 'OK' : ($sel['ok'] === false ? 'ERR' : '-') }}
                        </div>
                    </div>
                    <div class="p-3 rounded-lg bg-indigo-50 border border-slate-200">
                        <div class="text-xs text-slate-500">PWM Zona</div>
                        <div class="font-bold text-indigo-800 mt-0.5">{{ $sel['pwm'] }} / 255</div>
                        <div class="text-[11px] text-indigo-700">{{ $sel['pwm_label'] }}</div>
                    </div>
                    <div class="p-3 rounded-lg border {{ $sel['valve'] ? 'bg-emerald-50 border-emerald-200' : 'bg-slate-50 border-slate-200' }}">
                        <div class="text-xs text-slate-500">Valve V{{ $sel['id'] }}</div>
                        <div class="font-bold mt-0.5 {{ $sel['valve'] ? 'text-emerald-700' : 'text-slate-700' }}">
                            {{ $sel['valve'] ? 'TERBUKA' : 'TERTUTUP' }}
                        </div>
                    </div>
                </div>

                @if ($controlMode !== 'AUTO')
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        ESP32 sedang dalam mode <strong>{{ $rawMode }}</strong>, sehingga daftar rule aktif &amp; nilai &alpha; pada zona ini sengaja dikosongkan.
                    </div>
                @endif

                <div class="space-y-2">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Matriks Rule Fuzzy 3&times;3 (R1–R9) &amp; Nilai <span style="text-transform: none;">&alpha;</span>-Predikat
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs border border-slate-200 rounded-lg">
                            <thead class="bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold">Cahaya \ Tanah</th>
                                    <th class="px-3 py-2 text-center font-semibold">Basah (65–100%)</th>
                                    <th class="px-3 py-2 text-center font-semibold">Lembab (35–75%)</th>
                                    <th class="px-3 py-2 text-center font-semibold">Kering (0–45%)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                @foreach ($matrixRows as $mRow)
                                    <tr>
                                        <td class="px-3 py-2 font-semibold text-slate-700 bg-slate-50">{{ $mRow['label'] }}</td>
                                        @foreach ($mRow['cells'] as $rNum)
                                            @php
                                                $alphaVal = $alphaMap[$rNum] ?? 0.0;
                                                $isActive = $alphaVal > 0.0;
                                                $outLabel = $fuzzyRulesMeta[$rNum]['output'];
                                                $cellStyle = $isActive
                                                    ? ($outLabel === 'Kencang' ? 'background:#ffe4e6; border:1px solid #fecdd3;' : ($outLabel === 'Sedang' ? 'background:#fef3c7; border:1px solid #fde68a;' : 'background:#e0e7ff; border:1px solid #c7d2fe;'))
                                                    : '';
                                            @endphp
                                            <td class="px-3 py-2 text-center" style="{{ $cellStyle }}">
                                                <div class="font-mono font-bold {{ $isActive ? 'text-slate-900' : 'text-slate-500' }}">R{{ $rNum }}</div>
                                                <div class="{{ $isActive ? 'text-slate-800 font-semibold' : 'text-slate-500' }}">{{ $outLabel }}</div>
                                                <div class="font-mono mt-0.5 {{ $isActive ? 'text-indigo-800 font-bold' : 'text-slate-500' }}">
                                                    &alpha; = {{ number_format($alphaVal, 2) }}
                                                </div>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        Catatan: Jika seluruh rule aktif menghasilkan defuzzifikasi centroid <strong>&lt; 65</strong>, ESP32 memaksa <strong>PWM = 0 (Mati)</strong> dan katup tetap tertutup walaupun terdapat nilai &alpha; &gt; 0.
                    </p>
                </div>
            </div>
        </div>
    @endif
</div>
