<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:24px;background:#f5f5f4;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;color:#1c1917;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e7e5e4;border-radius:12px;padding:28px;">
        <p style="margin:0 0 8px;font-size:13px;font-weight:600;color:#005f33;">{{ $schoolName }}</p>
        <h1 style="margin:0 0 16px;font-size:20px;">{{ $heading }}</h1>
        <p style="margin:0 0 12px;font-size:14px;line-height:1.6;">{{ $text }}</p>
        <p style="margin:0 0 4px;font-size:12px;color:#78716c;">Nomor pendaftaran</p>
        <p style="margin:0 0 16px;font-size:20px;font-weight:700;letter-spacing:0.05em;">{{ $registrationNumber }}</p>
        @if ($note)
            <p style="margin:0 0 4px;font-size:12px;color:#78716c;">Catatan dari sekolah</p>
            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;white-space:pre-line;">{{ $note }}</p>
        @endif
        <p style="margin:0 0 20px;">
            <a href="{{ $url }}" style="display:inline-block;background:#005f33;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 18px;border-radius:8px;">
                Periksa hasil pendaftaran
            </a>
        </p>
        <hr style="border:none;border-top:1px solid #e7e5e4;margin:24px 0 12px;">
        <p style="margin:0;font-size:12px;color:#78716c;">Abaikan email ini bila Anda tidak mendaftar di sekolah tersebut.</p>
    </div>
</body>
</html>
