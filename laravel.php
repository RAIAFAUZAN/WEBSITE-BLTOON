<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\CallableDispatcher;
use Illuminate\Routing\Contracts\CallableDispatcher as CallableDispatcherContract;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;

$container = new Container();
Container::setInstance($container);

$events = new Dispatcher($container);
$router = new Router($events, $container);

$container->instance('events', $events);
$container->instance(Dispatcher::class, $events);
$container->instance(Container::class, $container);
$container->bind(CallableDispatcherContract::class, CallableDispatcher::class);

$renderStatus = static function (): Response {
    $installedVersion = class_exists(\Illuminate\Foundation\Application::class)
        ? \Illuminate\Foundation\Application::VERSION
        : 'installed';

    $html = '<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laravel Bridge - BLToon</title>
    <style>
      :root {
        --green: #00d883;
        --ink: #111827;
        --muted: #64748b;
        --line: #dbe5f1;
        --soft: #f4f8fb;
      }
      * { box-sizing: border-box; }
      body {
        margin: 0;
        min-height: 100vh;
        font-family: Inter, system-ui, -apple-system, Segoe UI, Arial, sans-serif;
        color: var(--ink);
        background:
          radial-gradient(900px 420px at 0% 0%, rgba(0, 216, 131, 0.14), transparent 56%),
          linear-gradient(180deg, #f8fbff 0%, #eef5f9 100%);
      }
      .wrap {
        width: min(1120px, calc(100% - 40px));
        margin: 0 auto;
        padding: 42px 0;
      }
      .nav {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 28px;
      }
      .brand,
      .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 42px;
        border-radius: 12px;
        font-weight: 900;
        text-decoration: none;
      }
      .brand {
        padding: 0 14px;
        color: #fff;
        background: var(--green);
      }
      .btn {
        padding: 0 18px;
        color: #111827;
        background: #fff;
        border: 1px solid var(--line);
      }
      .hero {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(280px, 0.8fr);
        gap: 22px;
        align-items: stretch;
      }
      .card {
        border: 1px solid var(--line);
        border-radius: 28px;
        background: rgba(255, 255, 255, 0.82);
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.08);
        padding: 30px;
      }
      .eyebrow {
        display: inline-flex;
        padding: 8px 13px;
        border-radius: 999px;
        background: #dcfff0;
        color: #07814f;
        font-size: 13px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.04em;
      }
      h1 {
        margin: 18px 0 12px;
        max-width: 760px;
        font-size: clamp(38px, 7vw, 72px);
        line-height: 0.9;
        letter-spacing: -0.07em;
      }
      p {
        margin: 0;
        color: var(--muted);
        font-size: 18px;
        line-height: 1.7;
      }
      .status {
        display: grid;
        gap: 12px;
      }
      .status-row {
        display: flex;
        justify-content: space-between;
        gap: 14px;
        padding: 14px;
        border-radius: 16px;
        background: var(--soft);
        border: 1px solid var(--line);
        color: #334155;
        font-weight: 800;
      }
      .status-row strong {
        color: #0f172a;
      }
      .next {
        margin-top: 22px;
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
      }
      .mini {
        padding: 18px;
        border-radius: 20px;
        border: 1px solid var(--line);
        background: #fff;
      }
      .mini strong {
        display: block;
        margin-bottom: 8px;
        font-size: 18px;
      }
      .mini span {
        color: var(--muted);
        line-height: 1.5;
      }
      @media (max-width: 840px) {
        .hero,
        .next {
          grid-template-columns: 1fr;
        }
      }
    </style>
  </head>
  <body>
    <main class="wrap">
      <nav class="nav">
        <a class="brand" href="index.html">BLToon</a>
        <a class="btn" href="home.html">Kembali ke Original</a>
      </nav>
      <section class="hero">
        <article class="card">
          <span class="eyebrow">Laravel Bridge Aktif</span>
          <h1>Laravel sudah terpasang di project BLToon.</h1>
          <p>Halaman ini memakai komponen Laravel lewat Composer tanpa mematikan struktur PHP lama. Dari sini project bisa dimigrasikan bertahap ke routes, controller, model, dan blade view.</p>
        </article>
        <aside class="card status">
          <div class="status-row"><span>Framework</span><strong>Laravel ' . htmlspecialchars($installedVersion, ENT_QUOTES, 'UTF-8') . '</strong></div>
          <div class="status-row"><span>PHP</span><strong>' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</strong></div>
          <div class="status-row"><span>Waktu server</span><strong>' . htmlspecialchars(Carbon::now('Asia/Jakarta')->format('d M Y, H:i'), ENT_QUOTES, 'UTF-8') . '</strong></div>
          <div class="status-row"><span>Status</span><strong>Siap dikembangkan</strong></div>
        </aside>
      </section>
      <section class="next">
        <div class="mini"><strong>1. Routes</strong><span>Pindahkan halaman baru ke route Laravel secara bertahap.</span></div>
        <div class="mini"><strong>2. Controllers</strong><span>Logika manga, chapter, profile, dan auth bisa dipisahkan dari file view.</span></div>
        <div class="mini"><strong>3. Models</strong><span>Tabel database lama bisa dipetakan ke Eloquent saat sudah siap migrasi.</span></div>
      </section>
    </main>
  </body>
</html>';

    return new Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
};

$router->get('/', $renderStatus);
$router->get('/laravel.php', $renderStatus);
$router->fallback($renderStatus);

$request = Request::capture();
$response = $router->dispatch($request);
$response->send();
