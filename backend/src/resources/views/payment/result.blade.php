<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - Paiminstore</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background: #F8FAFC;
            color: #0F172A;
            font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
        }
        main {
            width: 100%;
            max-width: 420px;
            padding: 32px 24px;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            background: #FFFFFF;
            text-align: center;
        }
        h1 { margin: 0 0 8px; font-size: 22px; color: #2F4B8F; }
        p { margin: 0; line-height: 1.6; color: #64748B; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
    </main>
</body>
</html>
