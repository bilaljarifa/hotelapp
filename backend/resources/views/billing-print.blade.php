<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <style>
        body { max-width: 48rem; margin: 2.5rem auto; padding: 0 1rem; font: 1rem/1.5 system-ui; color: #102c51; background: white; }
        header { border-bottom: 2px solid #123c79; }
        h1, h2 { color: #123c79; line-height: 1.2; }
        h1 { margin-top: .25rem; }
        header p { margin-bottom: .25rem; }
        table { width: 100%; border-collapse: collapse; font-size: .92rem; }
        th, td { padding: .5rem; border-bottom: 1px solid #cfdeed; text-align: right; overflow-wrap: anywhere; }
        th:first-child, td:first-child { text-align: left; }
        small { display: block; }
        button { background: #1758bc; color: white; border: 0; border-radius: .4rem; padding: .65rem 1rem; font: inherit; cursor: pointer; }
        @page { margin: 16mm; }
        @media print { button { display: none; } body { max-width: none; margin: 0; padding: 0; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <header><p>@yield('property')</p><h1>@yield('title')</h1></header>
    <main>@yield('content')</main>
    <button type="button" onclick="window.print()">Imprimer ou enregistrer en PDF</button>
</body>
</html>
