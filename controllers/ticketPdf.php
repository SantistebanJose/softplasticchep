<?php

/**
 * controllers/ticketPdf.php
 * Genera el comprobante de una venta como ticket térmico de 80 mm,
 * con logo y datos de la empresa, con la estructura de la representación
 * impresa de SUNAT (boleta/factura electrónica) lista para enlazar a un facturador.
 *
 * Uso: controllers/ticketPdf.php?id=123
 *
 * SIN DEPENDENCIAS: no usa FPDF ni ninguna librería externa. El PDF se
 * arma a mano (fuentes estándar Helvetica, líneas/cajas vectoriales y el
 * logo embebido como imagen RGB usando la extensión GD, que ya viene
 * incluida en casi cualquier instalación de PHP).
 *
 * Diseño pensado para impresoras térmicas: fondo blanco, texto negro,
 * encabezados centrados, separadores discretos y columnas alineadas bajo
 * su título (sin cajas ni rellenos).
 */

require_once __DIR__ . '/bd.php';
require_once __DIR__ . '/executeQuery.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/clssVerificarSession.php';
iniciarSesionSegura();
$usuarioTicket = exigirSesion();
exigirRol($usuarioTicket, ['administrador', 'ventas'], 'ventas');

// Evita que notices/warnings accidentales se mezclen con los bytes del PDF.
ob_start();

// =============================================================================
// DATOS DE LA EMPRESA (fijos — no vienen de la base de datos)
// =============================================================================

const EMPRESA_NOMBRE_COMERCIAL = 'Chepito Plastic';
const EMPRESA_RAZON_SOCIAL     = 'CHEPITO PLASTIC S.A.C.';
const EMPRESA_RUC              = '20613311620';
const EMPRESA_DIRECCION        = '';   // OBLIGATORIO para SUNAT: domicilio fiscal / establecimiento
const EMPRESA_TELEFONO         = '';   // opcional: ej. '987 654 321'
const EMPRESA_LOGO_PATH        = __DIR__ . '/../assets/img/logo.png';

// Tributación (para el desglose que pide la representación impresa SUNAT)
const IGV_TASA              = 0.18;
const PRECIOS_INCLUYEN_IGV  = true;   // true: el precio/monto_total ya trae IGV
const SUNAT_URL_CONSULTA    = '';     // ej. 'www.tufacturador.pe/consulta' (la da tu OSE/facturador)

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$sesionDespacho = [];
$despachoUid = strtolower(trim((string)($_GET['despacho'] ?? '')));
$esTraslado = preg_match('/^[a-f0-9]{32}$/', $despachoUid) === 1;
$esNotaVentaTraslado = $esTraslado && strtolower(trim((string)($_GET['documento'] ?? ''))) === 'nota_venta';
$esNotaVentaPuntoVenta = !$esTraslado && strtolower(trim((string)($_GET['documento'] ?? ''))) === 'nota_venta';
$esNotaVenta = $esNotaVentaTraslado || $esNotaVentaPuntoVenta;
$esTicketCarga = $esTraslado && !$esNotaVentaTraslado;
if (!$esTraslado && $id <= 0) {
    http_response_code(400);
    die('Venta inválida.');
}

$conectar = conectar_oll_BD();

if ($esTraslado) {
    $result = executeQuery($conectar, "
        SELECT mv.fecha_venta, mv.estado, mv.moneda, mv.js_session, mv.descuento_general,
               mv.cliente_ruc, mv.cliente AS cliente_nombre
        FROM movimiento_transporte_venta mv
        WHERE mv.js_session->>'registro_uid' = :uid AND mv.deleted_at IS NULL
    ", ['uid' => $despachoUid]);
    if (empty($result)) { http_response_code(404); die('Carga no encontrada.'); }
    $venta = $result[0];
    $sesionDespacho = json_decode((string)($venta['js_session'] ?? '{}'), true) ?: [];
    if ($esNotaVentaTraslado && strtoupper((string)$venta['estado']) !== 'E') { http_response_code(409); die('La nota de venta estará disponible cuando el despacho se registre como entregado.'); }
    if ($esNotaVentaTraslado && !empty($sesionDespacho['entregado_at'])) $venta['fecha_venta'] = date('Y-m-d H:i:s', strtotime((string)$sesionDespacho['entregado_at']));
    if ($esNotaVentaTraslado && empty($sesionDespacho['numero_nota_venta'])) {
        $serie = executeQuery($conectar, "SELECT nextval('public.nota_venta_transporte_numero_seq') AS numero");
        $sesionDespacho['numero_nota_venta'] = 'T001-' . str_pad((string)$serie[0]['numero'], 7, '0', STR_PAD_LEFT);
        executeNonQuery($conectar, "UPDATE movimiento_transporte_venta SET js_session=CAST(:session AS jsonb),update_at=NOW() WHERE js_session->>'registro_uid'=:uid AND deleted_at IS NULL", ['session'=>json_encode($sesionDespacho,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'uid'=>$despachoUid]);
    }
    if (!$esNotaVentaTraslado && empty($sesionDespacho['numero_ticket_carga'])) {
        $serie = executeQuery($conectar, "SELECT nextval('public.ticket_carga_transporte_numero_seq') AS numero");
        $sesionDespacho['numero_ticket_carga'] = 'C001-' . str_pad((string)$serie[0]['numero'], 7, '0', STR_PAD_LEFT);
        executeNonQuery($conectar, "UPDATE movimiento_transporte_venta SET js_session=CAST(:session AS jsonb),update_at=NOW() WHERE js_session->>'registro_uid'=:uid AND deleted_at IS NULL", ['session'=>json_encode($sesionDespacho,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'uid'=>$despachoUid]);
    }
    $vendedorDespacho = $sesionDespacho['vendedor']['nombre'] ?? 'No registrado';
    $venta['codigo'] = $esNotaVentaTraslado ? (string)$sesionDespacho['numero_nota_venta'] : (string)$sesionDespacho['numero_ticket_carga'];
    $venta['monto_total'] = (float)($sesionDespacho['monto_total_pen'] ?? 0);
    $venta['vendedor_nombre'] = $vendedorDespacho;
    $venta['cliente_ruc'] = $venta['cliente_ruc'] === '99999999' ? '' : $venta['cliente_ruc'];
    $items = executeQuery($conectar, "SELECT producto,unidad_venta_corto,cantidad,precio_unitario_manual,sub_total_calcular,descuento FROM rel_venta_producto WHERE js_session->>'registro_uid'=:uid AND deleted_at IS NULL ORDER BY created_at", ['uid' => $despachoUid]);
    $venta['subtotal_ticket'] = array_sum(array_map(static fn($it) => max(0,(float)$it['sub_total_calcular']-(float)$it['descuento']), $items));
    $items = array_map(static fn($it) => ['producto'=>$it['producto'],'unidad_venta_corto'=>$it['unidad_venta_corto'],'cantidad'=>$it['cantidad'],'precio_unitario'=>$it['precio_unitario_manual'],'subtotal'=>max(0,(float)$it['sub_total_calcular']-(float)$it['descuento'])], $items);
    $monedaCobro = strtoupper((string)($sesionDespacho['moneda_cobro'] ?? $venta['moneda'] ?? 'PEN'));
    $monedaVenta = 'PEN';
    $tipoCambioVenta = $sesionDespacho['tipo_cambio'] ?? [];
    $pagosMonedaVenta = $sesionDespacho['pagos'] ?? [];
    $pagos = array_map(static fn($p) => ['medio_pago'=>$p['medio_pago']??'','forma_pago'=>$p['forma_pago']??'','monto'=>$p['monto']??0,'referencia'=>$p['referencia']??'','cuenta_nombre'=>$p['cuenta_nombre']??'','titular'=>$p['cuenta_titular']??''], $pagosMonedaVenta);
    $venta['estado'] = strtoupper((string)$venta['estado']) === 'R' ? 'rechazada' : (strtoupper((string)$venta['estado']) === 'E' ? 'entregada' : 'en ruta');
} else {
    $result = executeQuery($conectar, "
    SELECT v.codigo, v.fecha_venta, v.monto_total, v.estado, v.js_items, v.js_session,
           v.cliente_ruc, COALESCE(p.razon_social, 'Clientes Varios') AS cliente_nombre,
           COALESCE(u.nombre_completo, 'No registrado') AS vendedor_nombre
    FROM venta v
    LEFT JOIN proveedor p ON p.ruc = v.cliente_ruc
    LEFT JOIN usuario u ON u.id = v.vendedor_usuario_id
    WHERE v.id = :id
    ", ['id' => $id]);

if (empty($result)) {
    http_response_code(404);
    die('Venta no encontrada.');
}

    $venta = $result[0];
    $items = json_decode($venta['js_items'], true) ?: [];
    $sesionVentaPOS = json_decode((string)($venta['js_session'] ?? '{}'), true) ?: [];
    if ($esNotaVentaPuntoVenta) {
        if (empty($sesionVentaPOS['numero_nota_venta'])) {
            $serie = executeQuery($conectar, "SELECT nextval('public.nota_venta_transporte_numero_seq') AS numero");
            $sesionVentaPOS['numero_nota_venta'] = 'T001-' . str_pad((string)$serie[0]['numero'], 7, '0', STR_PAD_LEFT);
            executeNonQuery($conectar, 'UPDATE venta SET js_session=CAST(:session AS jsonb) WHERE id=:id', [
                'session' => json_encode($sesionVentaPOS, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'id' => $id,
            ]);
        }
        $venta['codigo'] = (string)$sesionVentaPOS['numero_nota_venta'];
    }
    $datosMonedaVenta = ($sesionVentaPOS['venta_moneda'] ?? []);
    $monedaCobro = strtoupper((string)($datosMonedaVenta['moneda_cobro'] ?? $datosMonedaVenta['moneda'] ?? 'PEN'));
    $monedaVenta = strtoupper((string)($datosMonedaVenta['moneda_precio'] ?? $datosMonedaVenta['moneda'] ?? 'PEN'));
    $tipoCambioVenta = $datosMonedaVenta['tipo_cambio'] ?? [];
    $pagosMonedaVenta = $datosMonedaVenta['pagos'] ?? [];
    $pagos = array_map(static fn($p) => [
            'medio_pago' => $p['medio_pago'] ?? 'Pago anterior',
            'forma_pago' => $p['forma_pago'] ?? '',
            'monto' => $p['monto'] ?? 0,
            'referencia' => $p['referencia'] ?? '',
            'cuenta_nombre' => $p['cuenta_nombre'] ?? '',
            'titular' => $p['titular'] ?? '',
            'moneda' => $p['moneda'] ?? $monedaCobro,
        ], $pagosMonedaVenta);
}
if ($esTraslado) {
    $datosMonedaVenta = ['tipo_cambio'=>$tipoCambioVenta,'pagos'=>$pagosMonedaVenta,'monto_total_cobro'=>(float)($sesionDespacho['monto_total_cobro']??$venta['monto_total'])];
}
$simboloMonedaVenta = ticketPrefijoMoneda($monedaVenta);

// =============================================================================
// GENERADOR DE PDF MÍNIMO (sin librerías)
// =============================================================================

/**
 * Convierte los bytes de una imagen (PNG/JPG/GIF/WebP, se detecta por el
 * contenido, no por la extensión) en RGB crudo, reducida a $maxPx de ancho
 * como máximo y mezclando la transparencia sobre fondo blanco.
 * Devuelve null si GD no está habilitado o la imagen no se puede leer.
 */
function ticketImagenRGB(string $bytes, int $maxPx = 384): ?array
{
    if ($bytes === '' || !function_exists('imagecreatefromstring')) {
        return null;
    }
    $src = @imagecreatefromstring($bytes);
    if ($src === false) {
        return null;
    }
    if (!imageistruecolor($src)) {
        imagepalettetotruecolor($src);
    }

    $w0 = imagesx($src);
    $h0 = imagesy($src);
    $w  = min($w0, $maxPx);
    $h  = max(1, (int) round($h0 * ($w / $w0)));

    // Reducción conservando la transparencia original
    $img = imagecreatetruecolor($w, $h);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagecopyresampled($img, $src, 0, 0, 0, 0, $w, $h, $w0, $h0);
    imagedestroy($src);

    $raw = '';
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgba    = imagecolorat($img, $x, $y);
            $alphaGD = ($rgba >> 24) & 0x7F; // GD: 0 = opaco, 127 = transparente
            $factor  = (127 - $alphaGD) / 127;
            $raw .= chr((int) round((($rgba >> 16) & 0xFF) * $factor + 255 * (1 - $factor)))
                  . chr((int) round((($rgba >> 8) & 0xFF) * $factor + 255 * (1 - $factor)))
                  . chr((int) round(($rgba & 0xFF) * $factor + 255 * (1 - $factor)));
        }
    }
    imagedestroy($img);

    return ['ancho' => $w, 'alto' => $h, 'rgb' => $raw];
}

/** Carga el logo desde disco. Si falla, deja el motivo en el log de errores de PHP. */
function cargarLogoComoRGB(string $path): ?array
{
    if (!function_exists('imagecreatefromstring')) {
        error_log('ticketPdf: la extensión GD no está habilitada (activa extension=gd en php.ini y reinicia Apache).');
        return null;
    }
    if (!is_file($path)) {
        error_log('ticketPdf: no existe el logo en ' . $path);
        return null;
    }
    $logo = ticketImagenRGB((string) file_get_contents($path));
    if ($logo === null) {
        error_log('ticketPdf: no se pudo leer la imagen del logo (' . $path . ').');
    }
    return $logo;
}

/**
 * Lienzo de ticket. Se dibuja de arriba hacia abajo con un cursor ($y,
 * medido desde el borde superior). Al final se conoce la altura exacta
 * y se arma el PDF con esa altura: ni sobra papel ni se corta nada.
 */
final class TicketPdf
{
    public float $ancho;
    public float $margen;
    public float $y = 0.0;

    private string $ops = '';
    private array $imagenes = [];

    // Anchos de Helvetica (por 1000 unidades) para los caracteres ASCII 32..126
    private const ANCHO_REG = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];
    // Anchos de Helvetica-Bold
    private const ANCHO_BOLD = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];
    // Letra base de cada carácter acentuado (0xC0..0xFF en Windows-1252),
    // para medir á, é, ñ, Ó, etc. con el ancho de su letra sin tilde.
    private const MAPA_ACENTOS =
        'AAAAAAACEEEEIIIIDNOOOOO+OUUUUYPB' .
        'aaaaaaaceeeeiiiidnooooo+ouuuuypy';

    public function __construct(float $ancho, float $margen)
    {
        $this->ancho  = $ancho;
        $this->margen = $margen;
    }

    // ── Texto ────────────────────────────────────────────────────────────────

    /** UTF-8 -> Windows-1252 (lo que espera WinAnsiEncoding). */
    public static function cp1252(string $s): string
    {
        $r = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s) : false;
        if ($r === false && function_exists('mb_convert_encoding')) {
            $r = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        return $r === false ? $s : $r;
    }

    private static function anchoCar(int $b, bool $bold): int
    {
        $tabla = $bold ? self::ANCHO_BOLD : self::ANCHO_REG;
        if ($b >= 32 && $b <= 126) {
            return $tabla[$b - 32];
        }
        if ($b >= 0xC0) {
            $mapa = self::MAPA_ACENTOS;
            return $tabla[ord($mapa[$b - 0xC0]) - 32];
        }
        if ($b === 0xA1) return $tabla[ord('!') - 32]; // ¡
        if ($b === 0xBF) return $tabla[ord('?') - 32]; // ¿
        return 556;
    }

    /** Ancho en puntos de un texto (UTF-8) con la fuente/tamaño dados. */
    public function medir(string $texto, float $size, bool $bold = false): float
    {
        $s = self::cp1252($texto);
        $total = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $total += self::anchoCar(ord($s[$i]), $bold);
        }
        return $total * $size / 1000;
    }

    /** Parte un texto en líneas que quepan en $max puntos de ancho. */
    public function envolver(string $texto, float $size, bool $bold, float $max): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return [];
        }
        $out = [];
        $actual = '';
        foreach (preg_split('/\s+/u', $texto) as $palabra) {
            $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            if ($this->medir($prueba, $size, $bold) <= $max) {
                $actual = $prueba;
                continue;
            }
            if ($actual !== '') {
                $out[] = $actual;
                $actual = '';
            }
            // Palabra más ancha que la línea: se parte por caracteres
            while (mb_strlen($palabra, 'UTF-8') > 1 && $this->medir($palabra, $size, $bold) > $max) {
                $n = mb_strlen($palabra, 'UTF-8') - 1;
                while ($n > 1 && $this->medir(mb_substr($palabra, 0, $n, 'UTF-8'), $size, $bold) > $max) {
                    $n--;
                }
                $out[]   = mb_substr($palabra, 0, $n, 'UTF-8');
                $palabra = mb_substr($palabra, $n, null, 'UTF-8');
            }
            $actual = $palabra;
        }
        if ($actual !== '') {
            $out[] = $actual;
        }
        return $out;
    }

    /** Reduce el tamaño de letra hasta que el texto quepa en $max puntos. */
    public function ajustar(string $texto, float $size, bool $bold, float $max, float $minimo = 7.0): float
    {
        while ($size > $minimo && $this->medir($texto, $size, $bold) > $max) {
            $size -= 0.5;
        }
        return $size;
    }

    /**
     * Escribe una línea en la posición actual ($y = borde superior de la
     * línea; NO avanza el cursor). align: left | center | right.
     * $x1/$x2 delimitan la zona (por defecto, todo el ancho útil).
     */
    public function texto(
        string $texto,
        float $size,
        bool $bold = false,
        string $align = 'left',
        ?float $x1 = null,
        ?float $x2 = null,
        bool $blanco = false
    ): void {
        $x1 = $x1 ?? $this->margen;
        $x2 = $x2 ?? ($this->ancho - $this->margen);

        $s = self::cp1252($texto);
        $w = $this->medir($texto, $size, $bold);
        if ($align === 'center') {
            $x = $x1 + (($x2 - $x1) - $w) / 2;
        } elseif ($align === 'right') {
            $x = $x2 - $w;
        } else {
            $x = $x1;
        }

        $baseline = $this->y + $size * 0.75; // la altura de mayúscula ≈ 0.72 del tamaño
        $esc = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);

        $this->ops .= sprintf(
            "BT %s /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $blanco ? '1 g' : '0 g',
            $bold ? 'F2' : 'F1',
            $size,
            $x,
            -$baseline,
            $esc
        );
    }

    /** Párrafo con salto de línea automático; avanza el cursor. */
    public function parrafo(
        string $texto,
        float $size,
        bool $bold = false,
        string $align = 'left',
        float $interlineado = 0.0,
        ?float $x1 = null,
        ?float $x2 = null
    ): void {
        $x1 = $x1 ?? $this->margen;
        $x2 = $x2 ?? ($this->ancho - $this->margen);
        $interlineado = $interlineado > 0 ? $interlineado : $size + 2.5;

        foreach ($this->envolver($texto, $size, $bold, $x2 - $x1) as $linea) {
            $this->texto($linea, $size, $bold, $align, $x1, $x2);
            $this->y += $interlineado;
        }
    }

    // ── Gráficos vectoriales ─────────────────────────────────────────────────

    public function lineaH(float $yTop, bool $punteada = false, float $grosor = 0.7): void
    {
        $this->ops .= sprintf(
            "q 0 G %.2F w %s 0 d %.2F %.2F m %.2F %.2F l S Q\n",
            $grosor,
            $punteada ? '[2.5 2]' : '[]',
            $this->margen,
            -$yTop,
            $this->ancho - $this->margen,
            -$yTop
        );
    }

    /** Línea corta centrada (separador discreto, como en el ticket de la librería). */
    public function lineaCentrada(float $yTop, float $w, float $grosor = 0.8): void
    {
        $x1 = ($this->ancho - $w) / 2;
        $this->ops .= sprintf(
            "q 0 G %.2F w [] 0 d %.2F %.2F m %.2F %.2F l S Q\n",
            $grosor,
            $x1,
            -$yTop,
            $x1 + $w,
            -$yTop
        );
    }

    /** Línea vertical (separador de columnas) desde $yTop hacia abajo $h puntos. */
    public function lineaV(float $x, float $yTop, float $h, float $grosor = 0.7): void
    {
        $this->ops .= sprintf(
            "q 0 G %.2F w [] 0 d %.2F %.2F m %.2F %.2F l S Q\n",
            $grosor,
            $x,
            -$yTop,
            $x,
            -($yTop + $h)
        );
    }

    public function rectRelleno(float $x, float $yTop, float $w, float $h): void
    {
        $this->ops .= sprintf("q 0 g %.2F %.2F %.2F %.2F re f Q\n", $x, -($yTop + $h), $w, $h);
    }

    public function rectBorde(float $x, float $yTop, float $w, float $h, float $grosor = 1.0): void
    {
        $this->ops .= sprintf(
            "q 0 G %.2F w %.2F %.2F %.2F %.2F re S Q\n",
            $grosor,
            $x + $grosor / 2,
            -($yTop + $h) + $grosor / 2,
            $w - $grosor,
            $h - $grosor
        );
    }

    /** Imagen centrada, escalada para caber en $maxAncho x $maxAlto; avanza el cursor. */
    public function imagen(array $img, float $maxAncho, float $maxAlto): void
    {
        $escala = min($maxAncho / $img['ancho'], $maxAlto / $img['alto']);
        $dw = $img['ancho'] * $escala;
        $dh = $img['alto'] * $escala;
        $x  = ($this->ancho - $dw) / 2;

        $this->imagenes[] = $img;
        $this->ops .= sprintf(
            "q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n",
            $dw,
            $dh,
            $x,
            -($this->y + $dh),
            count($this->imagenes)
        );
        $this->y += $dh;
    }

    // ── Armado del PDF ───────────────────────────────────────────────────────

    public function generar(float $margenInferior = 16.0): string
    {
        $alto = $this->y + $margenInferior;

        // El origen se traslada a la esquina superior izquierda: así todas las
        // coordenadas de arriba son simplemente -y.
        $contenido = sprintf("q 1 0 0 1 0 %.2F cm\n", $alto) . $this->ops . "Q\n";

        $xobj = '';
        foreach ($this->imagenes as $i => $_) {
            $xobj .= sprintf('/Im%d %d 0 R ', $i + 1, 7 + $i);
        }
        $recursos = '/Font << /F1 5 0 R /F2 6 0 R >>' . ($xobj !== '' ? " /XObject << {$xobj}>>" : '');

        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << %s >> /Contents 4 0 R >>',
                $this->ancho,
                $alto,
                $recursos
            ),
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];

        $streams = [];
        foreach ($this->imagenes as $i => $img) {
            $datos = gzcompress($img['rgb'], 6);
            $objetos[7 + $i] = sprintf(
                '<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length %d >>',
                $img['ancho'],
                $img['alto'],
                strlen($datos)
            );
            $streams[7 + $i] = $datos;
        }
        $totalObjs = 6 + count($this->imagenes);

        $out = "%PDF-1.4\n";
        $offsets = [];
        for ($i = 1; $i <= $totalObjs; $i++) {
            $offsets[$i] = strlen($out);
            if ($i === 4) {
                $out .= "4 0 obj\n<< /Length " . strlen($contenido) . " >>\nstream\n" . $contenido . "\nendstream\nendobj\n";
            } elseif (isset($streams[$i])) {
                $out .= "{$i} 0 obj\n{$objetos[$i]}\nstream\n" . $streams[$i] . "\nendstream\nendobj\n";
            } else {
                $out .= "{$i} 0 obj\n{$objetos[$i]}\nendobj\n";
            }
        }

        $xrefOffset = strlen($out);
        $n = $totalObjs + 1;
        $out .= "xref\n0 {$n}\n0000000000 65535 f \n";
        for ($i = 1; $i <= $totalObjs; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $out .= "trailer\n<< /Size {$n} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $out;
    }
}

/** Fila "Etiqueta: valor" con el valor alineado en columna y con salto de línea. */
function ticketFilaDato(TicketPdf $t, string $etiqueta, string $valor, float $xValor): void
{
    $lineas = $t->envolver($valor, 8, false, $t->ancho - $t->margen - $xValor);
    if (!$lineas) {
        return;
    }
    $t->texto($etiqueta, 8, true);
    foreach ($lineas as $linea) {
        $t->texto($linea, 8, false, 'left', $xValor);
        $t->y += 11;
    }
}

/** Fila "Concepto ........ S/ 0.00" (etiqueta a la izquierda, monto a la derecha). */
function ticketFilaMonto(TicketPdf $t, string $etiqueta, float $monto, string $moneda = 'PEN'): void
{
    $t->texto($etiqueta, 8, false, 'left');
    $t->texto(ticketPrefijoMoneda($moneda) . ' ' . number_format($monto, 2), 8, true, 'right');
    $t->y += 11.5;
}

function ticketPrefijoMoneda(string $moneda): string
{
    return match (strtoupper($moneda)) {
        'USD' => 'US$',
        'EUR' => 'EUR',
        default => 'S/',
    };
}

/** 5 -> "5", 2.5 -> "2.5" (sin ceros de sobra). */
function ticketNumero(float $n): string
{
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

/** Enteros 1..999 en letras. $apocopar: UNO -> UN (para "UN MIL", "UN MILLÓN"). */
function ticketLetras999(int $n, bool $apocopar): string
{
    $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS',
        'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    $decenas   = [3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA',
        8 => 'OCHENTA', 9 => 'NOVENTA'];
    $centenas  = [1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS',
        5 => 'QUINIENTOS', 6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS'];

    if ($n === 100) {
        return 'CIEN';
    }
    $partes = [];
    $c = intdiv($n, 100);
    $r = $n % 100;
    if ($c > 0) {
        $partes[] = $centenas[$c];
    }
    if ($r > 0) {
        if ($r < 30) {
            $partes[] = $unidades[$r];
        } else {
            $d = intdiv($r, 10);
            $u = $r % 10;
            $partes[] = $decenas[$d] . ($u > 0 ? ' Y ' . $unidades[$u] : '');
        }
    }
    $txt = implode(' ', $partes);
    if ($apocopar) {
        if (substr($txt, -9) === 'VEINTIUNO') {
            $txt = substr($txt, 0, -9) . 'VEINTIÚN';
        } elseif (substr($txt, -3) === 'UNO') {
            $txt = substr($txt, 0, -3) . 'UN';
        }
    }
    return $txt;
}

/** 3231.25 -> "SON: TRES MIL DOSCIENTOS TREINTA Y UNO CON 25/100 SOLES" */
function ticketMontoEnLetras(float $monto): string
{
    $centavosTotal = (int) round($monto * 100);
    $entero = intdiv($centavosTotal, 100);
    $cent   = $centavosTotal % 100;

    $millones = intdiv($entero, 1000000);
    $miles    = intdiv($entero % 1000000, 1000);
    $resto    = $entero % 1000;

    $partes = [];
    if ($millones > 0) {
        $partes[] = $millones === 1 ? 'UN MILLÓN' : ticketLetras999($millones, true) . ' MILLONES';
    }
    if ($miles > 0) {
        $partes[] = $miles === 1 ? 'MIL' : ticketLetras999($miles, true) . ' MIL';
    }
    if ($resto > 0) {
        $partes[] = ticketLetras999($resto, false);
    }
    $txt = $partes ? implode(' ', $partes) : 'CERO';

    return sprintf('SON: %s CON %02d/100 SOLES', $txt, $cent);
}

/**
 * Cadena que SUNAT pide dentro del código QR (se la pasas a la librería de QR
 * de tu facturador): RUC | tipo | serie | número | IGV | total | fecha | tipo doc. cliente | nro doc. cliente |
 * Tipo de doc. del cliente (catálogo 06): 1 = DNI, 6 = RUC, 0 = sin documento.
 */
function ticketSunatQrPayload(string $ruc, string $tipo, string $serie, string $numero, float $igv, float $total, string $fechaYmd, string $tipoDocCliente, string $numDocCliente): string
{
    return implode('|', [
        $ruc, $tipo, $serie, $numero,
        number_format($igv, 2, '.', ''), number_format($total, 2, '.', ''),
        $fechaYmd, $tipoDocCliente, $numDocCliente,
    ]) . '|';
}

// =============================================================================
// DATOS SUNAT (se llenan cuando enlaces el facturador)
// =============================================================================
// Mientras no exista comprobante electrónico emitido, el ticket sale como
// "NOTA DE VENTA" (documento interno). Cuando tu facturador devuelva los datos,
// guárdalos en la venta y llénalos aquí: el ticket pasa solo a modo SUNAT.
$sunat = [
    'tipo'   => $venta['sunat_tipo']   ?? null,   // '01' = factura, '03' = boleta
    'serie'  => $venta['sunat_serie']  ?? null,   // ej. 'B001' / 'F001'
    'numero' => $venta['sunat_numero'] ?? null,   // ej. 9  (se imprime como 00000009)
    'hash'   => $venta['sunat_hash']   ?? null,   // valor resumen (DigestValue) de la firma
    'qr_png' => null,                             // bytes PNG del QR (los entrega la librería de QR / el facturador)
];
$esElectronico = !$esTraslado && !empty($sunat['tipo']) && !empty($sunat['serie']) && !empty($sunat['numero']);

// =============================================================================
// ARMAR EL CONTENIDO DEL COMPROBANTE (TICKET TÉRMICO DE 80 mm)
// =============================================================================

// 80 mm = 226.77 pt. Con 12 pt de margen por lado quedan ~71.5 mm útiles,
// que es justo lo que imprimen la mayoría de térmicas de 80 mm (72 mm).
$t      = new TicketPdf(226.77, 12.0);
$xL     = $t->margen;
$xR     = $t->ancho - $t->margen;
$anchoU = $xR - $xL;

$docCliente = trim((string)($venta['cliente_ruc'] ?? ''));
$lenDoc     = strlen($docCliente);
$etiquetaDoc   = $lenDoc === 11 ? 'RUC:' : ($lenDoc === 8 ? 'DNI:' : 'Documento:');
$tipoDocCli    = $lenDoc === 11 ? '6' : ($lenDoc === 8 ? '1' : '0');

$montoTotalPen = (float)$venta['monto_total'];
$montoTotal = $monedaVenta === 'PEN'
    ? $montoTotalPen
    : (float)($datosMonedaVenta['monto_total_moneda'] ?? $montoTotalPen);
if ($esTraslado) {
    $opGravada = (float)($venta['subtotal_ticket'] ?? $montoTotal);
    $igv = 0.0;
} elseif (PRECIOS_INCLUYEN_IGV) {
    $opGravada = round($montoTotal / (1 + IGV_TASA), 2);
    $igv       = round($montoTotal - $opGravada, 2);
} else {
    $opGravada = $montoTotal;
    $igv       = round($montoTotal * IGV_TASA, 2);
    $montoTotal = round($opGravada + $igv, 2);
}

$t->y = 14.0;

// ── Logo + datos del emisor ──────────────────────────────────────────────────
$logo = cargarLogoComoRGB(EMPRESA_LOGO_PATH);
if ($logo !== null) {
    $t->imagen($logo, 130.0, 56.0);
    $t->y += 8;
}

$t->parrafo(EMPRESA_NOMBRE_COMERCIAL, 15, true, 'center', 18);
$t->parrafo(EMPRESA_RAZON_SOCIAL, 8, false, 'center', 11);
if (EMPRESA_DIRECCION !== '') {
    $t->parrafo(EMPRESA_DIRECCION, 7.5, false, 'center', 10);
}
if (EMPRESA_TELEFONO !== '') {
    $t->parrafo('Tel. ' . EMPRESA_TELEFONO, 7.5, false, 'center', 10);
}

$t->y += 2;
$t->parrafo('R.U.C. ' . EMPRESA_RUC, 9.5, true, 'center', 13);
$t->y += 4;

// ── Tipo de comprobante + serie-número (centrados, sin caja) ─────────────────
if ($esElectronico) {
    $tituloDoc = $sunat['tipo'] === '01' ? 'FACTURA ELECTRÓNICA' : 'BOLETA DE VENTA ELECTRÓNICA';
    $numeroDoc = $sunat['serie'] . '-' . str_pad((string)$sunat['numero'], 8, '0', STR_PAD_LEFT);
} else {
    $tituloDoc = $esNotaVenta ? 'NOTA DE VENTA' : ($esTraslado ? 'NOTA INTERNA DE CARGA' : 'NOTA DE VENTA');
    $numeroDoc = (string)$venta['codigo'];
}

$sizeTitulo = $t->ajustar($tituloDoc, 12, true, $anchoU, 8);
$t->texto($tituloDoc, $sizeTitulo, true, 'center');
$t->y += $sizeTitulo + 5;
$sizeNumero = $t->ajustar($numeroDoc, 13, true, $anchoU, 8);
$t->texto($numeroDoc, $sizeNumero, true, 'center');
$t->y += $sizeNumero + 9;

$t->lineaCentrada($t->y, 150.0, 0.8);
$t->y += 9;

if ($venta['estado'] === 'anulada') {
    $t->texto('*** VENTA ANULADA ***', 11, true, 'center');
    $t->y += 18;
}

// ── Datos de la operación y del adquirente ───────────────────────────────────
$etiquetas = ['Fecha emisión:', 'Cliente:', $etiquetaDoc, 'Moneda:', 'Vendedor:', 'Pago:', 'Tipo cambio:'];
if ($esTraslado) {
    $etiquetas[] = 'Fecha entrega:';
    $etiquetas[] = 'Estado:';
    $etiquetas[] = 'Parada:';
}
if ($esNotaVenta) {
    $etiquetas[] = 'Total venta:';
    $etiquetas[] = 'Total pagado:';
    $etiquetas[] = 'Saldo pendiente:';
}
$xValor = $xL;
foreach ($etiquetas as $e) {
    $xValor = max($xValor, $xL + $t->medir($e, 8, true));
}
$xValor += 6;

ticketFilaDato($t, $esNotaVentaTraslado ? 'Fecha entrega:' : ($esTraslado ? 'Fecha carga:' : 'Fecha emisión:'), date('d/m/Y  H:i', strtotime($venta['fecha_venta'])), $xValor);
ticketFilaDato($t, 'Cliente:', (string)$venta['cliente_nombre'], $xValor);
if ($docCliente !== '') {
    ticketFilaDato($t, $etiquetaDoc, $docCliente, $xValor);
}
if (!$esTicketCarga) ticketFilaDato($t, 'Moneda:', $monedaVenta, $xValor);
ticketFilaDato($t, 'Vendedor:', (string)$venta['vendedor_nombre'], $xValor);
if ($esTraslado) {
    ticketFilaDato($t, 'Estado:', strtoupper((string)$venta['estado']), $xValor);
    if (!empty($sesionDespacho['ubicacion_destino'])) ticketFilaDato($t, 'Parada:', (string)$sesionDespacho['ubicacion_destino'], $xValor);
}
$nombresMedioPago = [
    'efectivo' => 'Efectivo',
    'deposito' => 'Depósito',
    'transferencia' => 'Transferencia',
    'yape' => 'Yape',
    'plin' => 'Plin',
];
if (!$esTicketCarga) {
foreach ($pagos as $indicePago => $pago) {
    $medioOriginal = (string)($pago['medio_pago'] ?? 'Pago');
    $medio = $nombresMedioPago[strtolower($medioOriginal)] ?? ucfirst(function_exists('mb_strtolower') ? mb_strtolower($medioOriginal, 'UTF-8') : strtolower($medioOriginal));
    if (!empty($pago['forma_pago'])) $medio .= ' / ' . (string)$pago['forma_pago'];
    $destino = trim((string)($pago['cuenta_nombre'] ?? ''));
    if (!empty($pago['titular'])) $destino .= ($destino !== '' ? ' · ' : '') . (string)$pago['titular'];
    if ($destino === '' && in_array(strtolower((string)$pago['medio_pago']), ['yape', 'plin'], true)) $destino = 'del vendedor';
    $pagoMoneda = strtoupper((string)($pagosMonedaVenta[$indicePago]['moneda'] ?? $monedaCobro));
    $montoPagoImpreso = (float)($pagosMonedaVenta[$indicePago]['monto'] ?? $pago['monto']);
    $textoPago = $medio . ($destino !== '' ? ' · ' . $destino : '') . ': ' . ticketPrefijoMoneda($pagoMoneda) . ' ' . number_format($montoPagoImpreso, 2);
    ticketFilaDato($t, 'Pago:', $textoPago, $xValor);
}
if (!$pagos) {
    ticketFilaDato($t, 'Pago:', $esNotaVentaTraslado ? 'Pendiente de cobro' : 'No registrado', $xValor);
}
}
if ($esNotaVenta) {
    if ($esNotaVentaTraslado) {
        $totalNota = (float)($sesionDespacho['monto_total_cobro'] ?? 0);
        $pagadoNota = (float)($sesionDespacho['monto_pagado'] ?? array_sum(array_map(static fn($p) => (float)($p['monto'] ?? 0), $pagosMonedaVenta)));
        $saldoNota = max(0, (float)($sesionDespacho['saldo_pendiente'] ?? ($totalNota - $pagadoNota)));
    } else {
        $totalNota = (float)($datosMonedaVenta['monto_total_cobro'] ?? $datosMonedaVenta['monto_total_moneda'] ?? $montoTotalPen);
        $pagadoNota = array_sum(array_map(static fn($p) => (float)($p['monto'] ?? 0), $pagosMonedaVenta));
        $saldoNota = max(0, round($totalNota - $pagadoNota, 2));
    }
    ticketFilaDato($t, 'Total venta:', ticketPrefijoMoneda($monedaCobro) . ' ' . number_format($totalNota, 2), $xValor);
    ticketFilaDato($t, 'Total pagado:', ticketPrefijoMoneda($monedaCobro) . ' ' . number_format($pagadoNota, 2), $xValor);
    ticketFilaDato($t, 'Saldo pendiente:', ticketPrefijoMoneda($monedaCobro) . ' ' . number_format($saldoNota, 2), $xValor);
}
if ($monedaCobro !== 'PEN') {
    $tasaDatoTicket = (float)($tipoCambioVenta['tasa_aplicada'] ?? $tipoCambioVenta['venta'] ?? 0);
    if ($tasaDatoTicket > 0) {
        ticketFilaDato($t, 'Tipo cambio:', number_format($tasaDatoTicket, 4) . ' (' . strtoupper((string)($tipoCambioVenta['fuente'] ?? 'oficial')) . ')', $xValor);
    }
}

$t->y += 4;

// ── Tabla de ítems: limpia, sin cajas; cada columna alineada bajo su título ──
if ($esTicketCarga) {
    //            CANT.        UNID.         PRODUCTO
    $colX     = [$xL, $xL + 40, $xL + 98, $xR];
    $titulos  = ['CANT.', 'UNID.', 'PRODUCTO'];
    $alineas  = ['center', 'center', 'left'];
    $colDet   = 2;
} else {
    //            DESCRIPCIÓN    CANT.            P.U              TOTAL
    $colX     = [$xL, $xR - 128, $xR - 98, $xR - 52, $xR];
    $titulos  = ['DESCRIPCIÓN', 'CANT.', 'P.U', 'TOTAL'];
    $alineas  = ['left', 'center', 'right', 'right'];
    $colDet   = 0;
}
$ultimaCol = count($alineas) - 1;
$zonaCol = static function (int $i) use ($colX, $alineas, $ultimaCol): array {
    return [
        $colX[$i] + ($alineas[$i] === 'left' ? 0 : 1),
        $colX[$i + 1] - ($alineas[$i] === 'right' && $i === $ultimaCol ? 0 : 3),
    ];
};

// Cabecera: línea arriba y abajo, títulos en negrita
$t->lineaH($t->y, false, 0.8);
$t->y += 5;
foreach ($titulos as $i => $titulo) {
    [$zx1, $zx2] = $zonaCol($i);
    $t->texto($titulo, 7.5, true, $alineas[$i], $zx1, $zx2);
}
$t->y += 12;
$t->lineaH($t->y, false, 0.5);
$t->y += 7;

// ── Ítems ────────────────────────────────────────────────────────────────────
$totalItems = count($items);
$n = 0;
foreach ($items as $it) {
    $n++;
    $codProd = trim((string)($it['producto_codigo'] ?? ''));
    $nombre  = trim(($codProd !== '' ? $codProd . ' - ' : '') . ($it['producto'] ?? ''));
    $color   = trim((string)($it['color'] ?? ''));
    if ($color === 'Sin color (registro legado)') {
        $color = '';
    }

    $cantNum = ticketNumero((float)($it['cantidad'] ?? 0));
    $unidad  = trim((string)($it['unidad_venta_corto'] ?? ''));
    $precioItem = (float)($monedaVenta === 'PEN' ? ($it['precio_unitario'] ?? 0) : ($it['precio_unitario_moneda'] ?? $it['precio_unitario'] ?? 0));
    $subtotalItem = (float)($monedaVenta === 'PEN' ? ($it['subtotal'] ?? 0) : ($it['subtotal_moneda'] ?? $it['subtotal'] ?? 0));
    $precioTxt   = $simboloMonedaVenta . ' ' . number_format($precioItem, 2);
    $subtotalTxt = $simboloMonedaVenta . ' ' . number_format($subtotalItem, 2);

    [$dx1, $dx2] = $zonaCol($colDet);
    $sizeNom  = $esTicketCarga ? 9.0 : 8.0;
    $interNom = $sizeNom + 2.5;
    $altoNombre = count($t->envolver($nombre, $sizeNom, $esTicketCarga, $dx2 - $dx1)) * $interNom;
    $altoColor  = $color !== '' ? count($t->envolver('Color: ' . $color, 7, false, $dx2 - $dx1)) * 9.5 : 0.0;
    $filaY = $t->y;

    if ($esTicketCarga) {
        [$cx1, $cx2] = $zonaCol(0);
        $t->texto($cantNum, 10, true, 'center', $cx1, $cx2);
        if ($unidad !== '') {
            [$ux1, $ux2] = $zonaCol(1);
            $sizeU = $t->ajustar($unidad, 8.5, true, $ux2 - $ux1, 6.0);
            $t->y = $filaY + 1;
            $t->texto($unidad, $sizeU, true, 'center', $ux1, $ux2);
        }
        $altoCols = 12.0;
    } else {
        [$cx1, $cx2] = $zonaCol(1);
        $t->texto($cantNum, 8.5, true, 'center', $cx1, $cx2);
        if ($unidad !== '') {
            $sizeU = $t->ajustar($unidad, 6.5, false, $cx2 - $cx1, 5.5);
            $t->y = $filaY + 10.5;
            $t->texto($unidad, $sizeU, false, 'center', $cx1, $cx2);
        }
        [$px1, $px2] = $zonaCol(2);
        $t->y = $filaY;
        $t->texto($precioTxt, $t->ajustar($precioTxt, 8, false, $px2 - $px1, 5.5), false, 'right', $px1, $px2);
        [$tx1, $tx2] = $zonaCol(3);
        $t->texto($subtotalTxt, $t->ajustar($subtotalTxt, 8, true, $tx2 - $tx1, 5.5), true, 'right', $tx1, $tx2);
        $altoCols = $unidad !== '' ? 19.0 : 12.0;
    }

    // Descripción / producto (con salto de línea dentro de su columna)
    $t->y = $filaY;
    $t->parrafo($nombre, $sizeNom, $esTicketCarga, 'left', $interNom, $dx1, $dx2);
    if ($color !== '') {
        $t->parrafo('Color: ' . $color, 7, false, 'left', 9.5, $dx1, $dx2);
    }
    $t->y = $filaY + max($altoNombre + $altoColor, $altoCols);

    if ($n < $totalItems) {
        $t->y += 3;
        $t->lineaH($t->y, true, 0.4);
        $t->y += 6;
    }
}

$t->y += 5;
$t->lineaH($t->y, false, 0.8);
$t->y += 9;

if (!$esTicketCarga) {
// ── Totales (op. gravada, IGV, total) ────────────────────────────────────────
if ($esTraslado) {
    ticketFilaMonto($t, 'Subtotal del despacho', $opGravada, $monedaVenta);
    if ((float)($venta['descuento_general'] ?? 0) > 0) ticketFilaMonto($t, 'Descuento general', -(float)$venta['descuento_general'], $monedaVenta);
} else {
    ticketFilaMonto($t, 'Op. gravada', $opGravada, $monedaVenta);
    ticketFilaMonto($t, 'IGV ' . rtrim(rtrim(number_format(IGV_TASA * 100, 2, '.', ''), '0'), '.') . '%', $igv, $monedaVenta);
}
$t->y += 4;
$t->lineaCentrada($t->y, 150.0, 0.8);
$t->y += 8;

// Total: texto grande centrado, sin cajas
$totalTxt  = 'TOTAL: ' . $simboloMonedaVenta . ' ' . number_format($montoTotal, 2);
$sizeTotal = $t->ajustar($totalTxt, 15, true, $anchoU, 9);
$t->texto($totalTxt, $sizeTotal, true, 'center');
$t->y += $sizeTotal + 7;
$t->parrafo(ticketMontoEnLetras($montoTotal), 7.5, true, 'center', 10);
if ($monedaCobro !== 'PEN') {
    $t->y += 3;
    $tasaImpresion = (float)($tipoCambioVenta['tasa_aplicada'] ?? $tipoCambioVenta['venta'] ?? 0);
    if ($tasaImpresion > 0) {
        $origenImpresion = strtoupper((string)($tipoCambioVenta['fuente'] ?? 'oficial'));
        $montoCobroImpresion = (float)($datosMonedaVenta['monto_total_cobro'] ?? $datosMonedaVenta['monto_total_moneda'] ?? ($montoTotalPen / $tasaImpresion));
        $t->parrafo('Cobro: ' . ticketPrefijoMoneda($monedaCobro) . ' ' . number_format($montoCobroImpresion, 2) . ' · cambio ' . number_format($tasaImpresion, 4) . ' S/ por ' . $monedaCobro . ' (' . $origenImpresion . ')', 7, false, 'center', 9);
    }
}

}

// ── Mecanismo de seguridad SUNAT (solo si ya es comprobante electrónico) ─────
if ($esElectronico) {
    $t->y += 4;
    $t->lineaH($t->y, true);
    $t->y += 10;

    if (!empty($sunat['qr_png'])) {
        $qr = ticketImagenRGB((string)$sunat['qr_png'], 400);
        if ($qr !== null) {
            $t->imagen($qr, 84.0, 84.0);
            $t->y += 8;
        }
    }
    if (!empty($sunat['hash'])) {
        $t->parrafo('Hash: ' . $sunat['hash'], 6.5, false, 'center', 8);
        $t->y += 3;
    }
    $t->parrafo('Representación impresa de la ' . ($sunat['tipo'] === '01' ? 'Factura Electrónica' : 'Boleta de Venta Electrónica'), 7, false, 'center', 9);
    if (SUNAT_URL_CONSULTA !== '') {
        $t->parrafo('Consulte su documento en: ' . SUNAT_URL_CONSULTA, 7, false, 'center', 9);
    }
}

// ── Pie ──────────────────────────────────────────────────────────────────────
$t->y += 10;
$t->parrafo($esNotaVentaTraslado ? 'Venta registrada por despacho' : ($esTraslado ? 'Control de carga y entrega' : ($esNotaVentaPuntoVenta ? 'Venta registrada en Punto de Venta' : '¡Gracias por su compra!')), 10, true, 'center', 13);
if (!$esElectronico) {
    $t->parrafo($esNotaVenta ? 'Nota de venta interna · no es comprobante tributario' : ($esTraslado ? 'Documento interno de traslado · no es comprobante tributario ni registra pago en Punto de Venta' : 'Documento interno · no válido como comprobante de pago'), 6.5, false, 'center', 9);
}

$pdf = $t->generar(18.0);

if (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $venta['codigo'] . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;