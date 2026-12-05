<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Member statement · {{ $member->member_no }}</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body class="statement-download">
    <main class="statement-page">
        @include('statements.document')
    </main>
</body>
</html>
