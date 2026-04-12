<?php
require 'vendor/autoload.php';

use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;
use Psr\Http\Message\ServerRequestInterface;

$dataFile = __DIR__ . '/data.json';

if (!file_exists($dataFile)) {
    file_put_contents($dataFile, json_encode([], JSON_PRETTY_PRINT));
}

$server = new HttpServer(function (ServerRequestInterface $request) use ($dataFile) {
    $path = $request->getUri()->getPath();
    $method = $request->getMethod();

    // Home
    if ($path === '/' && $method === 'GET') {
        $html = file_get_contents(__DIR__ . '/index.html');
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $html);
    }

    // Contacto GET
    if ($path === '/contact' && $method === 'GET') {
        $html = file_get_contents(__DIR__ . '/contact.html');
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $html);
    }

    // Contacto POST
    if ($path === '/contact' && $method === 'POST') {
        $raw = (string) $request->getBody();
        parse_str($raw, $body);
        $nombre = htmlspecialchars($body['nombre'] ?? 'Anonimo');
        $correo = htmlspecialchars($body['correo'] ?? 'sin@correo.com');
        
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], '
            <!DOCTYPE html>
            <html>
            <head>
                <link rel="stylesheet" href="/style.css">
                <meta charset="UTF-8">
                <meta http-equiv="refresh" content="2;url=/">
            </head>
            <body style="background:#0f172a;color:white;text-align:center;padding:50px;">
                <h2 style="color:#38bdf8;">Mensaje Enviado</h2>
                <p>Nombre: ' . $nombre . '</p>
                <p>Correo: ' . $correo . '</p>
                <p>Redirigiendo al inicio...</p>
            </body>
            </html>
        ');
    }

    // API Data
    if ($path === '/data' && $method === 'GET') {
        $data = json_decode(file_get_contents($dataFile), true);
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($data));
    }

    // Agregar
    if ($path === '/add' && $method === 'POST') {
        $body = (string) $request->getBody();
        parse_str($body, $params);
        $nombre = trim($params['nombre'] ?? 'Producto sin nombre');
        
        $data = json_decode(file_get_contents($dataFile), true);
        $newId = !empty($data) ? max(array_column($data, 'id')) + 1 : 1;
        $data[] = ['id' => $newId, 'nombre' => $nombre];
        file_put_contents($dataFile, json_encode($data, JSON_PRETTY_PRINT));
        
        return new Response(302, ['Location' => '/']);
    }

    // Eliminar
    if ($path === '/delete' && $method === 'GET') {
        $query = $request->getQueryParams();
        $id = isset($query['id']) ? (int)$query['id'] : 0;
        
        $data = json_decode(file_get_contents($dataFile), true);
        $data = array_filter($data, fn($item) => $item['id'] !== $id);
        file_put_contents($dataFile, json_encode(array_values($data), JSON_PRETTY_PRINT));
        
        return new Response(302, ['Location' => '/']);
    }

    // Editar form
    if ($path === '/edit' && $method === 'GET') {
        $query = $request->getQueryParams();
        $id = isset($query['id']) ? (int)$query['id'] : 0;
        
        $data = json_decode(file_get_contents($dataFile), true);
        $producto = null;
        foreach ($data as $item) {
            if ($item['id'] === $id) {
                $producto = $item;
                break;
            }
        }
        
        if (!$producto) {
            return new Response(302, ['Location' => '/']);
        }
        
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], '
            <!DOCTYPE html>
            <html>
            <head>
                <link rel="stylesheet" href="/style.css">
                <meta charset="UTF-8">
            </head>
            <body style="background:#0f172a;color:white;text-align:center;padding:50px;">
                <h2 style="color:#38bdf8;">Editar Producto</h2>
                <form method="POST" action="/update">
                    <input type="hidden" name="id" value="' . $producto['id'] . '">
                    <input type="text" name="nombre" value="' . htmlspecialchars($producto['nombre']) . '" required style="padding:10px;width:300px;">
                    <br><br>
                    <button type="submit" style="background:#38bdf8;padding:10px 20px;border:none;border-radius:5px;cursor:pointer;">Guardar</button>
                </form>
                <br>
                <a href="/" style="color:#38bdf8;">← Volver</a>
            </body>
            </html>
        ');
    }

    // Actualizar
    if ($path === '/update' && $method === 'POST') {
        $body = (string) $request->getBody();
        parse_str($body, $params);
        $id = (int)($params['id'] ?? 0);
        $nombre = trim($params['nombre'] ?? '');
        
        $data = json_decode(file_get_contents($dataFile), true);
        foreach ($data as &$item) {
            if ($item['id'] === $id) {
                $item['nombre'] = $nombre;
                break;
            }
        }
        file_put_contents($dataFile, json_encode($data, JSON_PRETTY_PRINT));
        
        return new Response(302, ['Location' => '/']);
    }

    // Slow - Demostracion de simultaneidad
    if ($path === '/slow') {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <link rel="stylesheet" href="/style.css">
            <meta charset="UTF-8">
        </head>
        <body style="background:#0f172a;color:white;text-align:center;padding:50px;">
            <h1 style="color:#38bdf8;">Demostracion de Simultaneidad</h1>
            
            <div style="font-size:100px;margin:30px;background:#1e293b;padding:40px;border-radius:20px;display:inline-block;min-width:150px;" id="counter">
                5
            </div>
            
            <p><strong>Prueba esto:</strong> Abre otra pestana y ve a la pagina principal</p>
            <p>La pagina cargara <strong style="color:#38bdf8;">INMEDIATAMENTE</strong> sin esperar!</p>
            <p>Esto demuestra que el servidor NO se bloquea</p>
            
            <br>
            <a href="/" style="color:#38bdf8;text-decoration:none;">← Volver al inicio</a>
            
            <script>
                let segundos = 5;
                const counter = document.getElementById("counter");
                
                function bajarContador() {
                    if (segundos > 0) {
                        counter.textContent = segundos;
                        segundos--;
                        setTimeout(bajarContador, 1000);
                    } else {
                        counter.innerHTML = "OK";
                        counter.style.color = "#10b981";
                    }
                }
                
                bajarContador();
            </script>
        </body>
        </html>
        ';
        
        return new Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], $html);
    }

    // CSS
    if ($path === '/style.css') {
        $css = file_get_contents(__DIR__ . '/style.css');
        return new Response(200, ['Content-Type' => 'text/css'], $css);
    }

    // 404
    return new Response(404, ['Content-Type' => 'text/html; charset=UTF-8'], '
        <!DOCTYPE html>
        <html>
        <head><link rel="stylesheet" href="/style.css"></head>
        <body style="background:#0f172a;color:white;text-align:center;padding:50px;">
            <h1 style="color:#ef4444;">404</h1>
            <p>Pagina no encontrada</p>
            <a href="/" style="color:#38bdf8;">← Volver</a>
        </body>
        </html>
    ');
});

$socket = new SocketServer('0.0.0.0:8080');
$server->listen($socket);

echo "\033[32mServidor ReactPHP corriendo\033[0m\n";
echo "\033[36mhttp://localhost:8080\033[0m\n";