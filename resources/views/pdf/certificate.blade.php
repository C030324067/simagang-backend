<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Sertifikat Magang - {{ $intern->name ?? 'Peserta' }}</title>
    @php
        $tabalongPath = public_path('images/logo-tabalong.png');
        $komdigiPath = public_path('images/logo-komdigi.png');
        $logoTabalong = is_file($tabalongPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($tabalongPath))
            : null;
        $logoKomdigi = is_file($komdigiPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($komdigiPath))
            : null;
        $photoPath = $intern?->profile_photo_path
            ? storage_path('app/public/'.$intern->profile_photo_path)
            : null;
        $photoData = $photoPath && is_file($photoPath)
            ? 'data:'.(mime_content_type($photoPath) ?: 'image/jpeg').';base64,'.base64_encode(file_get_contents($photoPath))
            : null;
        $isSmk = $education_level === 'SMK';
        $studentNumberLabel = $isSmk ? 'NISN' : 'NIM';
        $institutionName = $application?->institution_name ?? '-';
        $major = $application?->major ?? '-';
        $issuedDateText = \Carbon\Carbon::parse($issued_date)->locale('id')->translatedFormat('d F Y');
        $startDateText = $application?->start_date
            ? \Carbon\Carbon::parse($application->start_date)->locale('id')->translatedFormat('d F Y')
            : '-';
        $endDateText = $application?->end_date
            ? \Carbon\Carbon::parse($application->end_date)->locale('id')->translatedFormat('d F Y')
            : '-';
    @endphp
    <style>
        @page { size: 297mm 210mm; margin: 0; }
        * { box-sizing: border-box; color: #000000 !important; }
        html, body { margin: 0; padding: 0; background: #ffffff; color: #000000; font-family: 'DejaVu Sans', Arial, sans-serif; }
        table { border-collapse: collapse; }
        p { padding: 0; }

        .letterhead { width: 100%; table-layout: fixed; }
        .letterhead td { vertical-align: middle; }
        .letterhead-left, .letterhead-right { width: 16%; }
        .letterhead-left { padding-right: 14px; text-align: right; }
        .letterhead-right { padding-left: 14px; text-align: left; }
        .letterhead-left img, .letterhead-right img { display: block; height: 88px; width: auto; }
        .letterhead-left img { margin-left: auto; }
        .letterhead-right img { margin-right: auto; }
        .letterhead-center { width: 68%; text-align: center; }
        .government { margin: 0; font-size: 13.5pt; font-weight: bold; }
        .department { margin: 2px 0; font-size: 18pt; font-weight: bold; }
        .address { margin: 0; font-size: 8.5pt; }
        .contact { margin: 2px 0 0; font-size: 8pt; }
        .gold-divider { height: 0; margin: 5px 0 8px; border-bottom: 1.5px solid #b59449; }
        .certificate-title { margin: 0; font-family: 'DejaVu Serif', serif; font-size: 26pt; font-weight: bold; letter-spacing: 2px; text-align: center; }
        .certificate-number { margin: 2px 0 10px; font-size: 10pt; font-weight: bold; text-align: center; }
        .recipient-layout { width: 68%; margin: 0 auto; }
        .recipient-photo-cell { width: 115px; vertical-align: top; }
        .recipient-info { padding-left: 10px; vertical-align: top; }
        .photo-frame { width: 96px; height: 126px; border: 1.5px solid #000000; text-align: center; vertical-align: middle; overflow: hidden; }
        .photo-frame img { max-width: 94px; max-height: 124px; width: auto; height: auto; }
        .recipient-label { margin: 0 0 4px; font-size: 9.5pt; font-style: italic; }
        .biodata { width: 100%; font-size: 10pt; line-height: 1.35; }
        .biodata td { padding: 1px 0; vertical-align: top; }
        .biodata .label { width: 100px; }
        .biodata .colon { width: 12px; text-align: center; }
        .intern-name { font-weight: bold; text-transform: uppercase; }
        .description { width: 82%; margin: 12px auto 8px; font-size: 11pt; line-height: 1.35; text-align: center; }
        .result-badge { display: table; width: auto; min-width: 260px; max-width: 82%; margin: 4px auto 0; padding: 5px 44px; border: 1.5px solid #b59449; font-size: 13.5pt; font-weight: bold; line-height: 1.25; text-align: center; overflow-wrap: break-word; }
        .certificate-footer { width: 100%; margin-top: 10px; table-layout: fixed; }
        .certificate-footer td { vertical-align: bottom; }
        .qr-cell { width: 45%; }
        .qr-block { width: 158px; }
        .qr-box { width: 102px; height: 102px; margin: 0 auto; padding: 3px; border: 1px solid #000000; text-align: center; vertical-align: middle; }
        .qr-box img { width: 96px; height: 96px; }
        .qr-caption { margin-top: 3px; font-size: 7.5pt; text-align: center; }
        .qr-pending { width: 180px; margin: 0 auto; font-size: 8pt; line-height: 1.35; text-align: center; }
        .signature-kadis { width: 60%; font-size: 9.5pt; line-height: 1.3; text-align: right; }
        .signature-space { height: 87px; }
        .signature-name { font-weight: bold; text-decoration: underline; }
        .transcript-title { margin: 0; font-size: 15pt; font-weight: bold; text-align: center; }
        .transcript-divider { height: 0; margin: 4px 0 8px; border-bottom: 1.5px solid #000000; }
        .section-title { margin: 0 0 3px; font-size: 9pt; font-weight: bold; }
        .score-table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 8.5pt; }
        .score-table th, .score-table td { padding: 2px 6px; border: 1px solid #000000; color: #000000 !important; background: transparent; }
        .score-table .number { width: 30px; text-align: center; }
        .score-table .criteria { text-align: left; }
        .score-table th.criteria { text-align: center; }
        .score-table .score { width: 105px; text-align: center; }
        .summary { margin: 4px 0 7px; font-size: 8.5pt; font-weight: bold; line-height: 1.2; text-align: left; }
        .summary-grade { padding-left: 18px; }
        .grade-reference-title { margin: 0 0 3px; font-size: 8pt; font-weight: bold; text-align: left; }
        .grade-reference { width: 54%; table-layout: fixed; border-collapse: collapse; font-size: 7.5pt; text-align: center; }
        .grade-reference th, .grade-reference td { padding: 1.5px 5px; border: 1px solid #000000; text-align: center; }
        .bottom-layout { width: 100%; margin-top: 6px; table-layout: fixed; }
        .bottom-layout td { vertical-align: bottom; }
        .mentor-signature { width: 100%; padding-top: 10px; font-size: 9.5pt; line-height: 1.35; text-align: right; }
        .mentor-signature-space { height: 60px; }
        .certificate-watermark { position: fixed; z-index: 0; top: 59.7mm; left: 114.5mm; width: 68mm; height: auto; opacity: 0.12; }
        .certificate-content { position: relative; z-index: 1; }
    </style>
</head>
<body>
    @if ($logoTabalong)
        <img class="certificate-watermark" src="{{ $logoTabalong }}" alt="">
    @endif
    <div style="position: fixed; top: 8mm; left: 10mm; right: 10mm; bottom: 8mm; border: 4px solid #0f2c59;"></div>
    <div style="position: fixed; top: 9.8mm; left: 11.8mm; right: 11.8mm; bottom: 9.8mm; border: 1.5px solid #b59449;"></div>

    <div class="certificate-content" style="padding: 13mm 17mm 0 17mm;">
        <table style="width: 100%; height: 184mm; border-collapse: collapse;">
                <tr><td style="vertical-align: top;">
            <table class="letterhead">
                <tr>
                    <td class="letterhead-left">@if ($logoTabalong)<img src="{{ $logoTabalong }}" alt="Logo Kabupaten Tabalong">@endif</td>
                    <td class="letterhead-center">
                        <p class="government">PEMERINTAH KABUPATEN TABALONG</p>
                        <p class="department">DINAS KOMUNIKASI DAN INFORMATIKA</p>
                        <p class="address">Jl. Cempaka No. 38 Tanjung, Tabalong, Kalimantan Selatan 71513</p>
                        <p class="contact">Telepon (0526) 2023169 · diskominfo.tabalongkab.go.id · diskominfo@tabalongkab.go.id</p>
                    </td>
                    <td class="letterhead-right">@if ($logoKomdigi)<img src="{{ $logoKomdigi }}" alt="Logo KOMDIGI">@endif</td>
                </tr>
            </table>
            <div class="gold-divider"></div>
            <h1 class="certificate-title">SERTIFIKAT</h1>
            <p class="certificate-number">Nomor : {{ $certificate->certificate_number ?? '-' }}</p>

            <table class="recipient-layout">
                <tr>
                    <td class="recipient-photo-cell">
                        <div class="photo-frame">
                            @if ($photoData)
                                <img src="{{ $photoData }}" alt="Pas foto peserta" style="max-width: 94px; max-height: 124px; width: auto; height: auto;">
                            @else
                                <table style="width: 100%; height: 100%; border-collapse: collapse;">
                                    <tr><td style="text-align: center; vertical-align: middle;">PAS FOTO 3x4</td></tr>
                                </table>
                            @endif
                        </div>
                    </td>
                    <td class="recipient-info">
                        <p class="recipient-label">Diberikan kepada:</p>
                        <table class="biodata">
                            <tr><td class="label">Nama</td><td class="colon">:</td><td class="value intern-name">{{ $intern->name ?? 'Peserta Magang' }}</td></tr>
                            <tr><td class="label">{{ $studentNumberLabel }}</td><td class="colon">:</td><td class="value">{{ $application?->student_number ?? '-' }}</td></tr>
                            <tr><td class="label">Jurusan</td><td class="colon">:</td><td class="value">{{ $major }}</td></tr>
                            <tr><td class="label">Asal Institusi</td><td class="colon">:</td><td class="value">{{ $institutionName }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>

            <p class="description">Telah mengikuti program magang selama {{ $duration_months }} bulan terhitung dari tanggal {{ $startDateText }} s/d {{ $endDateText }} dengan hasil:</p>
            <div class="result-badge">{{ $grade_description }}</div>
                </td></tr>
                <tr><td style="vertical-align: bottom;">
        <table class="certificate-footer">
            <tr>
                <td class="qr-cell">
                    <div class="qr-block">
                        @if (! empty($qr_code_data_uri))
                            <table class="qr-box"><tr><td>
                                <img src="{{ $qr_code_data_uri }}" alt="QR code verifikasi sertifikat">
                            </td></tr></table>
                            <div class="qr-caption">Pindai untuk verifikasi sertifikat</div>
                        @else
                            <div class="qr-pending">QR verifikasi akan tersedia setelah sertifikat diterbitkan.</div>
                        @endif
                    </div>
                </td>
                <td class="signature-kadis">
                    <div>Tanjung, {{ $issuedDateText }}</div>
                    <div>Kepala Dinas Komunikasi dan Informatika,</div>
                    <div class="signature-space"></div>
                    <div class="signature-name">Eddy Suryani, S.Sos, MA</div>
                    <div>Pembina Tk. I/(IV/b)</div>
                    <div>NIP 197412231994031004</div>
                </td>
            </tr>
        </table>
                </td></tr>
        </table>
    </div>

    <div style="page-break-before: always;"></div>

    <div class="certificate-content" style="padding: 13mm 17mm 0 17mm;">
        <table style="width: 100%; height: 184mm; border-collapse: collapse;">
                <tr><td style="vertical-align: top;">
        <h1 class="transcript-title">DAFTAR NILAI</h1>
        <div class="transcript-divider"></div>

        <table class="score-table">
            <thead><tr><th class="number">NO.</th><th class="criteria">KRITERIA PENILAIAN INSTITUSI</th><th class="score">NILAI</th></tr></thead>
            <tbody>
                @forelse ($criteria_scores as $index => $item)
                    <tr>
                        <td class="number">{{ $index + 1 }}</td>
                        <td class="criteria">{{ $item['criteria'] ?? 'Kriteria penilaian' }}</td>
                        <td class="score">{{ number_format((float) ($item['score'] ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr><td class="number">-</td><td class="criteria">Belum ada rincian kriteria</td><td class="score">-</td></tr>
                @endforelse
                <tr><td class="number"></td><td class="criteria"><strong>Nilai Akhir</strong></td><td class="score"><strong>{{ number_format((float) ($evaluation?->final_score ?? 0), 2) }}</strong></td></tr>
            </tbody>
        </table>

        <div class="summary">
            Nilai Akhir: {{ number_format((float) ($evaluation?->final_score ?? 0), 2) }} ({{ $grade_letter }})
            <span class="summary-grade">Sebutan: {{ mb_strtoupper($grade_description) }}</span>
        </div>

        <p class="grade-reference-title">KETERANGAN NILAI</p>
        <table class="grade-reference">
            <thead><tr><th>RENTANG</th><th>MUTU</th><th>SEBUTAN</th></tr></thead>
            <tbody>
                <tr><td>90 - 100</td><td>A</td><td>SANGAT BAIK</td></tr>
                <tr><td>80 - 89</td><td>B</td><td>BAIK</td></tr>
                <tr><td>60 - 79</td><td>C</td><td>CUKUP</td></tr>
                <tr><td>00 - 59</td><td>D</td><td>KURANG</td></tr>
            </tbody>
        </table>

                </td></tr>
                <tr><td style="vertical-align: bottom;">
        <table class="bottom-layout">
            <tr>
                <td class="mentor-signature">
                    <div>Tanjung, {{ $issuedDateText }}</div>
                    <div>{{ $kabid_position }}</div>
                    <div class="mentor-signature-space"></div>
                    <div class="signature-name">{{ $kabid_name ?: 'Nama Kabid belum tersedia' }}</div>
                    @if (! empty($kabid_nip))
                        <div>NIP {{ $kabid_nip }}</div>
                    @endif
                </td>
            </tr>
        </table>
                </td></tr>
        </table>
    </div>
</body>
</html>
