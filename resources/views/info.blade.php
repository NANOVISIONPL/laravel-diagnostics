<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Artisan</title>
</head>
<body>
    <main>
        <h1>Artisan</h1>
        <form method="post" action="{{ route('laravel-diagnostics.info') }}">
            @csrf
            <button type="submit" name="action" value="migrate:status">artisan migrate:status</button>
            <button type="submit" name="action" value="migrate">migrate</button>
            <button type="submit" name="action" value="log:show">log:show</button>
            <button type="submit" name="action" value="phpExtensions">PHP Extensions</button>
        </form>

        @if ($report !== null)
            <section aria-labelledby="artisan-output">
                <h2 id="artisan-output">Artisan output</h2>
                <pre style="background-color: black; overflow: auto; padding: 10px 15px; font-family: monospace; font-size: 0.7em; line-height: 1.3em; text-wrap: wrap">{!! $report['output'] !!}</pre>
                @foreach ($report['messages'] as $message)
                    <div>{!! $message !!}</div>
                @endforeach
            </section>
        @endif
    </main>
</body>
</html>
