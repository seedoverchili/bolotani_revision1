<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><title>{{ $subjectLine }}</title></head>
<body>
    <h1>{{ $subjectLine }}</h1>
    <p>Klik tautan berikut untuk melanjutkan. Tautan berlaku selama {{ $minutes }} menit.</p>
    <p><a href="{{ $url }}">{{ $actionLabel }}</a></p>
    <p>Jika Anda tidak meminta tindakan ini, abaikan email ini.</p>
</body>
</html>
