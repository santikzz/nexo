<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
</head>

<body>
    <p>Hello, {{ $user->name }}. Your sign-in code is:</p>
    <p style="font-size: 28px; font-weight: bold; letter-spacing: 6px;">{{ $code }}</p>
    <p>This code expires in {{ $minutes }} minutes and works only once.</p>
    <p>If you did not try to sign in, change your password now. Someone else knows it.</p>
</body>

</html>
