<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Letterhead preview</title>
<style> body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1b1d29; line-height: 1.45; } h1 { font-size: 15pt; margin: 0 0 10pt; } .muted { color: #626679; } </style>
</head><body>
@include('documents.letterhead', ['lh' => $lh, 'doc' => $doc, 'qr' => $qr])
<p class="muted">{{ now(config('app.display_timezone'))->format('j F Y') }}</p>
<h1>Letterhead preview</h1>
<p>This is how your academy's letters, statements and reports will look. Your logo, registered name, numbers and
address appear at the top of every page; each issued document carries its own number and a QR code that anyone can
scan to check it is genuine.</p>
<p>Change these details under Academy → Letterhead, and your company details above it.</p>
@include('documents.signature', ['lh' => $lh])
</body></html>
