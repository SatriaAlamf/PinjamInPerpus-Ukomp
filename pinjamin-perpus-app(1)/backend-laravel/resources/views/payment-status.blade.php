<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f3f4f6;
            color: #111827;
        }
        .wrap {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(17, 24, 39, 0.08);
            padding: 24px;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 22px;
        }
        p {
            margin: 0 0 16px;
            color: #4b5563;
        }
        .meta {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 12px;
            font-size: 14px;
        }
        .meta div {
            margin: 6px 0;
        }
        .label {
            color: #6b7280;
            display: inline-block;
            width: 140px;
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>{{ $title }}</h1>
        <p>{{ $note }}</p>

        <div class="meta">
            <div><span class="label">Order ID</span> {{ $orderId }}</div>
            <div><span class="label">Status</span> {{ $status }}</div>
            <div><span class="label">Status Code</span> {{ $code }}</div>
        </div>
    </div>
</div>
</body>
</html>
