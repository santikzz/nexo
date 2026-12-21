<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
</head>

<body>
    <p>{!! nl2br(e($body)) !!}</p>
    @if ($url)
        <p><a href="{{ $url }}">{{ $linkLabel ?? $url }}</a></p>
    @endif
    <p>{{ $senderName }} · {{ $projectName }}</p>
</body>

</html>
