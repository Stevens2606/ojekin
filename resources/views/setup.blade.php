<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Pemasangan Ojekin</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 46rem; margin: 2rem auto; padding: 0 1rem; color: #1f2937; }
        form { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; margin: .4rem 0; }
        button { padding: .45rem .8rem; cursor: pointer; }
        input { padding: .4rem; min-width: 16rem; }
        pre { background: #f3f4f6; padding: 1rem; white-space: pre-wrap; word-break: break-word; }
        .ok { color: #047857; } .gagal { color: #b91c1c; } .catatan { color: #6b7280; font-size: .9rem; }
    </style>
</head>
<body>
    <h1>Pemasangan Ojekin</h1>
    <p class="catatan">Pengganti terminal untuk hosting tanpa SSH. Kosongkan <code>OJEKIN_SETUP_TOKEN</code> di .env setelah selesai.</p>

    @if ($error)
        <p class="gagal">{{ $error }}</p>
    @endif

    @if ($result)
        <h2 class="{{ $result['ok'] ? 'ok' : 'gagal' }}">{{ $result['label'] }}: {{ $result['ok'] ? 'Selesai' : 'Gagal' }}</h2>
        <pre>{{ $result['output'] !== '' ? $result['output'] : '(tanpa keluaran)' }}</pre>
    @endif

    @foreach ($actions as $action => $label)
        <form method="post" action="{{ url('/pasang/'.$token) }}"
              @if ($action === 'migrate' || $action === 'blokir-demo') onsubmit="return confirm('{{ $label }}?')" @endif>
            <input type="hidden" name="aksi" value="{{ $action }}">
            @if ($action === 'buat-admin')
                <input type="email" name="email" placeholder="email admin" required maxlength="150">
            @endif
            <button type="submit">{{ $label }}</button>
        </form>
    @endforeach
</body>
</html>
