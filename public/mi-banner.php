<?php
// public/mi-banner.php
// Página pública para que un anunciante vea las estadísticas de su banner
// usando su código de acceso.
ini_set('display_errors', 0);
error_reporting(E_ALL);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis estadísticas - Consexvip</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#0a0a0f">
    <title>Mis estadísticas - Consexvip</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #0a0a0f;
            color: #e5e7eb;
            line-height: 1.6;
        }
        .container {
            max-width: 700px;
            margin: 40px auto;
            padding: 0 20px;
        }
        header {
            text-align: center;
            margin-bottom: 40px;
        }
        h1 {
            color: #fff;
            font-size: 2rem;
            margin-bottom: 8px;
        }
        p.subtitle {
            color: #9ca3af;
            font-size: 0.95rem;
        }
        .card {
            background: #131a1a;
            border: 1px solid #2d2d44;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
        }
        h2 {
            color: #fff;
            font-size: 1.25rem;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        h2 i { color: #ef4444; }
        .form-group {
            margin-bottom: 16px;
        }
        label {
            display: block;
            font-size: 0.875rem;
            color: #9ca3af;
            margin-bottom: 6px;
        }
        input[type="text"] {
            width: 100%;
            padding: 10px 14px;
            border-radius: 8px;
            border: 1px solid #374151;
            background: #0f172a;
            color: #fff;
            font-size: 1rem;
        }
        input[type="text"]:focus {
            outline: none;
            border-color: #ef4444;
        }
        button {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            background: #ef4444;
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            margin-top: 8px;
        }
        button:hover {
            background: #dc2626;
        }
        button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .result {
            margin-top: 24px;
            display: none;
        }
        .result.show {
            display: block;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: #1f2937;
            border: 1px solid #374151;
            border-radius: 10px;
            padding: 16px;
            text-align: center;
        }
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #fff;
        }
        .stat-label {
            font-size: 0.875rem;
            color: #9ca3af;
            margin-top: 4px;
        }
        .cta-button {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            margin-top: 16px;
        }
        .cta-button:hover {
            background: #1d4ed8;
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #9ca3af;
        }
        .empty-state i {
            font-size: 3rem;
            color: #4b5563;
            margin-bottom: 16px;
        }
        .cta-banner {
            margin-top: 24px;
            background: #1f2937;
            border: 1px dashed #ef4444;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
        }
        .cta-button-small {
            display: inline-block;
            margin-top: 12px;
        }
        .error {
            color: #ef4444;
            font-size: 0.875rem;
            margin-top: 8px;
        }
        .loading {
            text-align: center;
            padding: 20px;
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Mis Estadísticas</h1>
            <p class="subtitle">Ingresa tu código de acceso para ver las métricas de tu banner publicitario</p>
        </header>

        <div class="card">
            <h2><i class="fas fa-search"></i> Buscar tu banner</h2>
            <form id="buscarForm" onsubmit="event.preventDefault(); buscarBanner();">
                <div class="form-group">
                    <label for="codigo">Código de acceso</label>
                    <input type="text" id="codigo" placeholder="Ej: A1B2C3" maxlength="12" autocomplete="off">
                </div>
                <button type="submit">Buscar banner</button>
            </form>
            <div id="error" class="error"></div>
        </div>

        <div id="resultado" class="result">
            <div class="card">
                <h2><i class="fas fa-chart-bar"></i> Estadísticas de tu banner</h2>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-value" id="imp">0</div>
                        <div class="stat-label">Impresiones</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value" id="clics">0</div>
                        <div class="stat-label">Clics</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value" id="ctr">0.0%</div>
                        <div class="stat-label">CTR (Tasa de clics)</div>
                    </div>
                </div>

                <div style="margin-top: 20px;">
                    <p><strong>Estado:</strong> <span id="estado"></span></p>
                    <p><strong>Estado de pago:</strong> <span id="estadoPago"></span></p>
                    <p><strong>Vigente desde:</strong> <span id="fechaInicio"></span></p>
                    <p><strong>Hasta:</strong> <span id="fechaFin"></span></p>
                    <p><strong>Ubicación:</strong> <span id="ubicacion"></span></p>
                </div>

                <a href="#" id="enlaceBanner" class="cta-button">
                    <i class="fas fa-external-link-alt"></i> Ir a tu anuncio
                </a>
            </div>
        </div>

        <div class="empty-state" id="vacio">
            <i class="fas fa-user-slash"></i>
            <h3>No hay ningún banner con ese código</h3>
            <p>Revisa el código de acceso o contacta al administrador si crees que hay un error.</p>
        </div>

        <div class="cta-banner" id="ctaBanner">
            <p style="color: #fff; font-weight: 600;">¿No tienes un banner aún?</p>
            <p style="color: #9ca3af; font-size: 0.9rem;">Contacta al administrador para publicar tu perfil en Consexvip.</p>
            <a href="/publicidad" class="cta-button">Quiero anunciar mi perfil</a>
        </div>
    </div>

    <script>
        const codigoInput = document.getElementById('codigo');
        const resultado = document.getElementById('resultado');
        const vacio = document.getElementById('vacio');
        const ctaBanner = document.getElementById('ctaBanner');
        const errorDiv = document.getElementById('error');

        function buscarBanner() {
            const codigo = codigoInput.value.trim();
            if (!codigo) {
                errorDiv.textContent = 'Ingresa tu código de acceso';
                return;
            }
            errorDiv.textContent = '';

            fetch(`https://www.consexvip.cl/api/banners/verificar-codigo.php?codigo=${encodeURIComponent(codigo)}`)
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const b = data.banner;
                        document.getElementById('imp').textContent = b.impresiones;
                        document.getElementById('clics').textContent = b.clics;
                        document.getElementById('ctr').textContent = b.ctr + '%';
                        document.getElementById('estado').textContent = b.estado;
                        document.getElementById('estadoPago').textContent = b.estado_pago;
                        document.getElementById('fechaInicio').textContent = b.fecha_inicio;
                        document.getElementById('fechaFin').textContent = b.fecha_fin || 'Sin fecha de fin';
                        document.getElementById('ubicacion').textContent = b.ubicacion;
                        document.getElementById('enlaceBanner').href = b.enlace_url;

                        resultado.classList.add('show');
                        vacio.style.display = 'none';
                        ctaBanner.style.display = 'none';
                    } else {
                        resultado.classList.remove('show');
                        vacio.style.display = 'block';
                        ctaBanner.style.display = 'block';
                    }
                })
                .catch(() => {
                    errorDiv.textContent = 'Error de conexión. Intenta de nuevo.';
                });
        }

        codigoInput.addEventListener('keypress', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                buscarBanner();
            }
        });
    </script>

    <!-- Font Awesome para iconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</body>
</html>
