<?php
session_start();
require 'db.php';

// Verificar autenticación
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$error = '';
$success = '';

try {
    // --- Agregar producto ---
    if (isset($_POST['add_product'])) {
        $nombre = $_POST['nombre'];
        $precio = $_POST['precio'];
        $stock = $_POST['stock'];
        $imagen = $_POST['imagen']; // nombre del archivo

        if (!empty($nombre) && is_numeric($precio) && is_numeric($stock)) {
            $stmt = $pdo->prepare('INSERT INTO productos (usuario_id, nombre, precio, stock, imagen) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$user_id, $nombre, $precio, $stock, $imagen]);
            $success = 'Producto agregado exitosamente.';
        } else {
            $error = 'Datos del producto inválidos.';
        }
    }

    // --- Actualizar stock ---
    if (isset($_POST['update_stock'])) {
        $producto_id = $_POST['producto_id'];
        $stock = $_POST['stock'];

        if (is_numeric($stock) && $stock >= 0) {
            $stmt = $pdo->prepare('UPDATE productos SET stock = ? WHERE id = ? AND usuario_id = ?');
            $stmt->execute([$stock, $producto_id, $user_id]);
            $success = 'Stock actualizado.';
        } else {
            $error = 'Cantidad de stock inválida.';
        }
    }

    // --- Registrar venta ---
    if (isset($_POST['add_sale'])) {
        $producto_id = $_POST['producto_id'];
        $cantidad = $_POST['cantidad'];

        if (empty($producto_id) || !is_numeric($cantidad) || $cantidad <= 0) {
            $error = 'Datos de venta inválidos.';
        } else {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT stock FROM productos WHERE id = ? AND usuario_id = ? FOR UPDATE');
            $stmt->execute([$producto_id, $user_id]);
            $producto = $stmt->fetch();

            if ($producto && $producto['stock'] >= $cantidad) {
                $stmt = $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE id = ? AND usuario_id = ?');
                $stmt->execute([$cantidad, $producto_id, $user_id]);

                $stmt = $pdo->prepare('INSERT INTO ventas (usuario_id, producto_id, cantidad) VALUES (?, ?, ?)');
                $stmt->execute([$user_id, $producto_id, $cantidad]);

                $pdo->commit();
                $success = 'Venta registrada exitosamente.';
            } else {
                $pdo->rollBack();
                $error = 'No hay stock suficiente para esta venta.';
            }
        }
    }

    // --- Eliminar venta ---
    if (isset($_POST['delete_sale'])) {
        $venta_id = $_POST['venta_id'];

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT producto_id, cantidad FROM ventas WHERE id = ? AND usuario_id = ?');
        $stmt->execute([$venta_id, $user_id]);
        $venta = $stmt->fetch();

        if ($venta) {
            $stmt = $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE id = ? AND usuario_id = ?');
            $stmt->execute([$venta['cantidad'], $venta['producto_id'], $user_id]);

            $stmt = $pdo->prepare('DELETE FROM ventas WHERE id = ? AND usuario_id = ?');
            $stmt->execute([$venta_id, $user_id]);

            $pdo->commit();
            $success = 'Venta eliminada (stock devuelto).';
        } else {
            $pdo->rollBack();
            $error = 'No se pudo encontrar la venta.';
        }
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $error = 'Error de base de datos: ' . $e->getMessage();
}

// --- Obtener productos y ventas ---
$stmt_productos = $pdo->prepare('SELECT * FROM productos WHERE usuario_id = ? ORDER BY nombre');
$stmt_productos->execute([$user_id]);
$productos = $stmt_productos->fetchAll();

$stmt_ventas = $pdo->prepare('
    SELECT v.id, v.cantidad, v.fecha_venta, p.nombre AS producto_nombre, p.precio 
    FROM ventas v
    JOIN productos p ON v.producto_id = p.id
    WHERE v.usuario_id = ?
    ORDER BY v.fecha_venta DESC
    LIMIT 50
');
$stmt_ventas->execute([$user_id]);
$ventas = $stmt_ventas->fetchAll();

// --- Resumen rápido ---
$stmt_totales = $pdo->prepare('
    SELECT 
        (SELECT COUNT(*) FROM productos WHERE usuario_id = ?) AS total_productos,
        (SELECT COUNT(*) FROM ventas WHERE usuario_id = ?) AS total_ventas,
        (SELECT IFNULL(SUM(v.cantidad * p.precio),0) 
         FROM ventas v 
         JOIN productos p ON v.producto_id = p.id 
         WHERE v.usuario_id = ?) AS ingresos_totales
');
$stmt_totales->execute([$user_id, $user_id, $user_id]);
$totales = $stmt_totales->fetch();
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard - Gestor de Ventas</title>
<link rel="stylesheet" href="style.css">
</head>
<body>

<nav class="navbar">
    <div class="navbar-content">
        <a href="dashboard.php" class="navbar-brand">Gestor de Ventas</a>
        <div>
            <span>Hola, <strong><?php echo htmlspecialchars($username); ?></strong></span>
            <a href="logout.php" class="navbar-logout">Cerrar Sesión</a>
        </div>
    </div>
</nav>

<div class="container-dashboard">

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="alert alert-success"><?php echo $success; ?></div>
<?php endif; ?>

<div class="grid-container">

    <!-- Resumen rápido -->
    <div>
        <div class="card-dashboard">
            <h2 class="h2-dash">Resumen Rápido</h2>
            <p><strong>Total de Productos:</strong> <?php echo $totales['total_productos']; ?></p>
            <p><strong>Total de Ventas:</strong> <?php echo $totales['total_ventas']; ?></p>
            <p><strong>Ingresos Totales:</strong> $<?php echo number_format($totales['ingresos_totales'],2); ?></p>
        </div>
    </div>

    <!-- Agregar producto -->
    <div>
        <div class="card-dashboard">
            <h2 class="h2-dash">Agregar Producto</h2>
            <form action="dashboard.php" method="POST">
                <div class="form-group">
                    <label for="nombre">Nombre del Producto</label>
                    <input type="text" id="nombre" name="nombre" class="form-input" required>
                </div>
                <div class="form-group">
                    <label for="precio">Precio</label>
                    <input type="number" id="precio" name="precio" class="form-input" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label for="stock">Stock Inicial</label>
                    <input type="number" id="stock" name="stock" class="form-input" min="0" required>
                </div>
                <div class="form-group">
                    <label for="imagen">Nombre de archivo de imagen (ej. audifonos.png)</label>
                    <input type="text" id="imagen" name="imagen" class="form-input">
                </div>
                <button type="submit" name="add_product" class="btn btn-primary">Agregar Producto</button>
            </form>
        </div>
    </div>

    <!-- Inventario -->
    <div>
        <div class="card-dashboard">
            <h2 class="h2-dash">Mi Inventario</h2>
            <div class="table-wrapper">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Imagen</th>
                            <th>Producto</th>
                            <th>Precio</th>
                            <th>Stock</th>
                            <th>Actualizar Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($productos)): ?>
                            <tr><td colspan="5" class="text-center">No hay productos en tu inventario.</td></tr>
                        <?php else: ?>
                            <?php foreach ($productos as $producto): ?>
                                <tr>
                                    <td>
                                        <?php if(!empty($producto['imagen'])): ?>
                                            <img src="img/<?php echo htmlspecialchars($producto['imagen']); ?>" 
                                                 alt="<?php echo htmlspecialchars($producto['nombre']); ?>" width="60">
                                        <?php else: ?>
                                            Sin imagen
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($producto['nombre']); ?></td>
                                    <td>$<?php echo number_format($producto['precio'], 2); ?></td>
                                    <td><?php echo $producto['stock']; ?></td>
                                    <td>
                                        <form action="dashboard.php" method="POST" style="display: flex; gap: 5px;">
                                            <input type="hidden" name="producto_id" value="<?php echo $producto['id']; ?>">
                                            <input type="number" name="stock" class="form-input" value="<?php echo $producto['stock']; ?>" min="0" style="width: 80px; padding: 4px 8px;">
                                            <button type="submit" name="update_stock" class="btn btn-primary btn-sm">Guardar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<!-- Ventas Recientes -->
<div>
    <div class="card-dashboard">
        <h2 class="h2-dash">Ventas Recientes</h2>
        <div class="table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>Cantidad</th>
                        <th>Precio Unitario</th>
                        <th>Total</th>
                        <th>Fecha</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($ventas)): ?>
                        <tr><td colspan="6" class="text-center">No hay ventas registradas.</td></tr>
                    <?php else: ?>
                        <?php foreach($ventas as $venta): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($venta['producto_nombre']); ?></td>
                                <td><?php echo $venta['cantidad']; ?></td>
                                <td>$<?php echo number_format($venta['precio'],2); ?></td>
                                <td>$<?php echo number_format($venta['cantidad']*$venta['precio'],2); ?></td>
                                <td><?php echo $venta['fecha_venta']; ?></td>
                                <td>
                                    <form action="dashboard.php" method="POST" style="display:inline;">
                                        <input type="hidden" name="venta_id" value="<?php echo $venta['id']; ?>">
                                        <button type="submit" name="delete_sale" class="btn btn-danger btn-sm" onclick="return confirm('¿Deseas eliminar esta venta?')">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</div>
</div>
</body>
</html>
