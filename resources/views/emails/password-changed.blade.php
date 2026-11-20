<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
</head>

<body>
    <p>Hello, {{ $user->name }}, the password of your {{ config('app.name') }} account was changed.</p>
    <p>If you did not change it, <a href="{{ $forgotUrl }}">reset your password now</a> and tell an admin.</p>
</body>

</html>
