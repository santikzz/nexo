<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
</head>

<body>
    <p>Hello, {{ $user->name }}, <a href="{{ $resetUrl }}">click here to choose a new password</a>.</p>
    <p>This link expires in {{ $minutes }} minutes and works only once.</p>
    <p>If you did not ask for a new password, ignore this email. Your password stays the same.</p>
    <p>{{ $resetUrl }}</p>
</body>

</html>
