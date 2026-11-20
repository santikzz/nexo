<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
</head>

<body>
    <p>Hello. {{ $inviterName }} invited you to {{ config('app.name') }}.</p>
    <p>Use this link to create your account:</p>
    <p><a href="{{ $url }}">Create my account</a></p>
    <p>The link is valid for {{ $days }} days and works one time. If you did not expect this invitation, ignore this email.</p>
    <p>{{ $url }}</p>
</body>

</html>
