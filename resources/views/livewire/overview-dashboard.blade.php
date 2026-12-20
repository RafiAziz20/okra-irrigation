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
            {{-- Status Node / Wi-Fi berbasis timeout 15 dtk --}}
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold {{ $nodeOnline ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                <span class="w-2 h-2 rounded-full {{ $nodeOnline ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                Wi-Fi: {{ $nodeOnline ? 'Terhubung' : 'Terputus' }}
            </span>

            {{-- Status MQTT --}}
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold {{ $mqttConnected ? 'bg-sky-50 text-sky-700 border border-sky-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                <span class="w-2 h-2 rounded-full {{ $mqttConnected ? 'bg-sky-500' : 'bg-amber-500' }}"></span>
                MQTT: {{ $mqttConnected ? 'Terhubung' : 'Terputus' }}
            </span>

            {{-- Pengganti RSSI (ESP32 belum mengirim WiFi.RSSI) --}}
            <span class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                Update: {{ $lastSeenHuman }}
            </span>

            {{-- Tombol Refresh Manual --}}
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

        {{-- Radiasi / Intensitas Cahaya (W/m² utama + lux pendamping estimasi) --}}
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
                <span class="text-xs font-medium px-2 py-0.5 rounded {{ $bh1750Ok === false ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700' }}">{{ $lightLabel }}</span>
            </div>
            @if ($bh1750Ok === false)
                <p class="text-xs text-rose-700 mt-2">Sensor BH1750 gagal terbaca (Fuzzy anggap 0 W/m² / Mendung)</p>
            @elseif ($estLightLux !== null)
                <p class="text-xs text-slate-500 mt-2">Est. BH1750 (&times;120): ~{{ number_format($estLightLux) }} lux &bull; Fuzzy 0–1000 W/m²</p>
            @else
                <p class="text-xs text-slate-500 mt-2">Sensor BH1750 &bull; Input Fuzzy 0–1000 W/m²</p>
            @endif
        </div>

        {{-- pH Tanah (1 desimal sesuai resolusi rawPH / 10.0) --}}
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
        {{-- Keputusan Logika Fuzzy Mamdani --}}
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

        {{-- Status Aktuator & Failsafe --}}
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

            {{-- Status Solenoid Valve V1 - V4 (klik untuk detail zona) --}}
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

    {{-- Panel Analitik Prediksi Machine Learning (dirombak di Revisi 5) --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Analitik Prediksi Machine Learning</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Perbandingan kebutuhan air &amp; proyeksi kelembapan tanah untuk <span class="font-medium text-slate-700">{{ $deviceId }}</span>
                </p>
            </div>
            @if ($latestPrediction)
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $latestPrediction['status'] === 'ready' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    Status ML: {{ $latestPrediction['status'] }}
                </span>
            @endif
        </div>

        @if ($latestPrediction && $latestPrediction['status'] === 'ready')
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-sky-700">Prediksi Kebutuhan Air</span>
                        <span class="font-mono text-xs text-slate-500">{{ $latestPrediction['model_version'] }}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-bold text-slate-900">{{ $latestPrediction['predicted_water_liters'] }}</span>
                        <span class="text-xs font-semibold px-2.5 py-1 rounded bg-sky-100 text-sky-800">
                            Durasi ML: {{ $latestPrediction['predicted_duration_sec'] }}
                        </span>
                    </div>
                    <div class="pt-2 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                        <span>Output Fuzzy: <strong class="text-slate-900">{{ $latestPrediction['fuzzy_output'] }}</strong></span>
                        <span>Update: <strong class="text-slate-800">{{ $latestPrediction['predicted_at'] }} WIB</strong></span>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-indigo-700">Prediksi Kelembapan Tanah</span>
                        <span class="text-xs font-medium px-2 py-0.5 rounded bg-indigo-100 text-indigo-800">
                            Horizon {{ $latestPrediction['horizon_minutes'] }} mnt
                        </span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-bold text-slate-900">{{ $latestPrediction['predicted_soil_moisture'] }}</span>
                        <span class="text-xs font-semibold px-2.5 py-1 rounded {{ str_starts_with($latestPrediction['moisture_drop_pct'], '-') ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            Drop: {{ $latestPrediction['moisture_drop_pct'] }}
                        </span>
                    </div>
                    <div class="pt-2 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600">
                        <span>Kelembapan Saat Ini: <strong class="text-slate-900">{{ $soilMoisture !== null ? number_format($soilMoisture, 1) . '%' : '-' }}</strong></span>
                        <span>Target Waktu: <strong class="text-slate-800">{{ $latestPrediction['target_time'] }}</strong></span>
                    </div>
                </div>
            </div>
        @else
            <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 text-sm text-slate-600">
                Prediksi Machine Learning belum tersedia atau masih menunggu data historis
                @if ($latestPrediction)
                    (<span class="font-semibold text-slate-800">{{ $latestPrediction['status'] }}</span> &bull; {{ $latestPrediction['predicted_at'] }} WIB).
                @else
                    (belum ada baris di tabel <code class="text-xs font-mono">ml_predictions</code>).
                @endif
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
                        <div class="text-[11px] text-slate-500">{{ $sel['label'] }}</div>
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
                        Matriks Rule Fuzzy 3&times;3 (R1–R9) &amp; Nilai &alpha;-Predikat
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
