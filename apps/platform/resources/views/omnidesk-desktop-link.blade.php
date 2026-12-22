<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Link KMJ OmniDesk</title>
</head>
<body>
    <main>
        <h1>Link KMJ OmniDesk</h1>
        <p>Allow the OmniDesk application you just opened on this computer to request a device-bound lease for your eligible organization license. Continue only if you started this request.</p>
        <form method="post" action="{{ route('omnidesk.desktop-link.approve') }}">
            @csrf
            <input type="hidden" name="consent" value="{{ $consent }}">
            <button type="submit">Approve device link</button>
        </form>
        <p><a href="{{ url('/dashboard') }}">Cancel</a></p>
    </main>
</body>
</html>
