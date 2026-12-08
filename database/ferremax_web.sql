SET SESSION time_zone = '+00:00';
ALTER TABLE Usuario
    ADD COLUMN IF NOT EXISTS Nombre_Usuario VARCHAR(100) UNIQUE,
    ADD COLUMN IF NOT EXISTS Fecha_Creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS Ultimo_Acceso DATETIME;
ALTER TABLE Cliente ADD UNIQUE INDEX IF NOT EXISTS ux_cliente_usuario (Id_Usuario);
ALTER TABLE Categoria ADD UNIQUE INDEX IF NOT EXISTS ux_categoria_nombre (Nombre);
ALTER TABLE Producto
    ADD COLUMN IF NOT EXISTS Codigo VARCHAR(50) UNIQUE,
    ADD COLUMN IF NOT EXISTS Subcategoria VARCHAR(80),
    ADD COLUMN IF NOT EXISTS Precio_Anterior DECIMAL(12,2) CHECK (Precio_Anterior >= 0),
    ADD COLUMN IF NOT EXISTS Calificacion DECIMAL(2,1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS Num_Resenas INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS Es_Nuevo BOOLEAN NOT NULL DEFAULT 0 CHECK (Es_Nuevo IN (0,1)),
    ADD COLUMN IF NOT EXISTS En_Oferta BOOLEAN NOT NULL DEFAULT 0 CHECK (En_Oferta IN (0,1)),
    ADD COLUMN IF NOT EXISTS Imagen VARCHAR(255),
    ADD COLUMN IF NOT EXISTS Imagenes TEXT,
    ADD COLUMN IF NOT EXISTS Descripcion_Corta TEXT;
UPDATE Producto SET Codigo=CONCAT('PRODUCTO-', Id_Producto) WHERE Codigo IS NULL;
ALTER TABLE Producto MODIFY Codigo VARCHAR(50) NOT NULL;
ALTER TABLE Carrito
    ADD COLUMN IF NOT EXISTS Cliente_Activo INT AS (CASE WHEN Estado = 'activo' THEN Id_Cliente END) PERSISTENT,
    ADD UNIQUE INDEX IF NOT EXISTS ux_carrito_activo (Cliente_Activo);
ALTER TABLE Detalle_Carrito ADD UNIQUE INDEX IF NOT EXISTS ux_detalle_carrito_producto (Id_Carrito, Id_Producto);

ALTER TABLE Usuario ADD FOREIGN KEY IF NOT EXISTS fk_usuario_rol (Id_Rol) REFERENCES Rol(Id_Rol);
ALTER TABLE Cliente ADD FOREIGN KEY IF NOT EXISTS fk_cliente_usuario (Id_Usuario) REFERENCES Usuario(Id_Usuario);
ALTER TABLE Direccion ADD FOREIGN KEY IF NOT EXISTS fk_direccion_cliente (Id_Cliente) REFERENCES Cliente(Id_Cliente);
ALTER TABLE Ferreteria ADD FOREIGN KEY IF NOT EXISTS fk_ferreteria_usuario (Id_Usuario) REFERENCES Usuario(Id_Usuario);
ALTER TABLE Producto ADD FOREIGN KEY IF NOT EXISTS fk_producto_ferreteria (Id_Ferreteria) REFERENCES Ferreteria(Id_Ferreteria);
ALTER TABLE Producto ADD FOREIGN KEY IF NOT EXISTS fk_producto_categoria (Id_Categoria) REFERENCES Categoria(Id_Categoria);
ALTER TABLE Inventario ADD FOREIGN KEY IF NOT EXISTS fk_inventario_producto (Id_Producto) REFERENCES Producto(Id_Producto);
ALTER TABLE Carrito ADD FOREIGN KEY IF NOT EXISTS fk_carrito_cliente (Id_Cliente) REFERENCES Cliente(Id_Cliente);
ALTER TABLE Detalle_Carrito ADD FOREIGN KEY IF NOT EXISTS fk_detalle_carrito_carrito (Id_Carrito) REFERENCES Carrito(Id_Carrito);
ALTER TABLE Detalle_Carrito ADD FOREIGN KEY IF NOT EXISTS fk_detalle_carrito_producto (Id_Producto) REFERENCES Producto(Id_Producto);

CREATE TABLE IF NOT EXISTS Pedido (
    Id_Pedido INT PRIMARY KEY AUTO_INCREMENT,
    Id_Cliente INT NOT NULL,
    Id_Carrito INT UNIQUE,
    Id_Direccion INT,
    Fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Estado VARCHAR(30) NOT NULL DEFAULT 'pendiente',
    Telefono_Contacto VARCHAR(30),
    Total DECIMAL(12, 2) CHECK (Total >= 0),
    FOREIGN KEY (Id_Cliente) REFERENCES Cliente(Id_Cliente),
    FOREIGN KEY (Id_Carrito) REFERENCES Carrito(Id_Carrito),
    FOREIGN KEY (Id_Direccion) REFERENCES Direccion(Id_Direccion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Detalle_Pedido (
    Nombre_Producto VARCHAR(150),
    Id_Detalle_Pedido INT PRIMARY KEY AUTO_INCREMENT,
    Id_Pedido INT NOT NULL,
    Id_Producto INT NOT NULL,
    Cantidad INT NOT NULL CHECK (Cantidad > 0),
    Precio_Unitario DECIMAL(12, 2) NOT NULL CHECK (Precio_Unitario >= 0),
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido),
    FOREIGN KEY (Id_Producto) REFERENCES Producto(Id_Producto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Reserva (
    Id_Reserva INT PRIMARY KEY AUTO_INCREMENT,
    Id_Cliente INT NOT NULL,
    Id_Usuario INT,
    Fecha_Creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Fecha_Limite DATETIME NOT NULL,
    Estado VARCHAR(30) NOT NULL,
    Observaciones TEXT,
    FOREIGN KEY (Id_Cliente) REFERENCES Cliente(Id_Cliente),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Reserva_Producto (
    Id_Reserva INT NOT NULL,
    Id_Producto INT NOT NULL,
    Cantidad INT NOT NULL CHECK (Cantidad > 0),
    Precio_Unitario DECIMAL(12, 2) NOT NULL CHECK (Precio_Unitario >= 0),
    PRIMARY KEY (Id_Reserva, Id_Producto),
    FOREIGN KEY (Id_Reserva) REFERENCES Reserva(Id_Reserva),
    FOREIGN KEY (Id_Producto) REFERENCES Producto(Id_Producto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Pago_Anticipado (
    Id_Pago_Anticipado INT PRIMARY KEY AUTO_INCREMENT,
    Id_Reserva INT NOT NULL,
    Valor_Abono DECIMAL(12, 2) NOT NULL CHECK (Valor_Abono > 0),
    Fecha_Pago TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Saldo_Pendiente DECIMAL(12, 2) CHECK (Saldo_Pendiente >= 0),
    Numero_Comprobante VARCHAR(60),
    FOREIGN KEY (Id_Reserva) REFERENCES Reserva(Id_Reserva)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Domiciliario (
    Id_Domiciliario INT PRIMARY KEY AUTO_INCREMENT,
    Id_Usuario INT NOT NULL,
    Vehiculo VARCHAR(80),
    Licencia VARCHAR(50),
    Zona_Cobertura VARCHAR(150),
    Disponibilidad BOOLEAN NOT NULL DEFAULT 1 CHECK (Disponibilidad IN (0, 1)),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Envio (
    Id_Envio INT PRIMARY KEY AUTO_INCREMENT,
    Id_Pedido INT NOT NULL UNIQUE,
    Metodo VARCHAR(20) NOT NULL DEFAULT 'standard',
    Id_Domiciliario INT,
    Tarifa DECIMAL(12, 2) NOT NULL CHECK (Tarifa >= 0),
    Impuesto DECIMAL(12, 2) NOT NULL DEFAULT 0 CHECK (Impuesto >= 0),
    Fecha_Generacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Estado VARCHAR(30) NOT NULL,
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido),
    FOREIGN KEY (Id_Domiciliario) REFERENCES Domiciliario(Id_Domiciliario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Entrega (
    Id_Entrega INT PRIMARY KEY AUTO_INCREMENT,
    Id_Reserva INT NOT NULL,
    Id_Domiciliario INT NOT NULL,
    Fecha DATE NOT NULL,
    Hora TIME NOT NULL,
    Id_Receptor TEXT,
    Numero_Comprobante VARCHAR(60),
    FOREIGN KEY (Id_Reserva) REFERENCES Reserva(Id_Reserva),
    FOREIGN KEY (Id_Domiciliario) REFERENCES Domiciliario(Id_Domiciliario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Venta (
    Id_Venta INT PRIMARY KEY AUTO_INCREMENT,
    Id_Pedido INT UNIQUE,
    Id_Reserva INT,
    Id_Usuario INT,
    Fecha_Venta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Descuento DECIMAL(12, 2) NOT NULL DEFAULT 0 CHECK (Descuento >= 0),
    Impuesto DECIMAL(12, 2) NOT NULL DEFAULT 0 CHECK (Impuesto >= 0),
    Total DECIMAL(12, 2) NOT NULL CHECK (Total >= 0),
    Estado VARCHAR(30) NOT NULL,
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido),
    FOREIGN KEY (Id_Reserva) REFERENCES Reserva(Id_Reserva),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Factura (
    Id_Factura INT PRIMARY KEY AUTO_INCREMENT,
    Id_Venta INT NOT NULL UNIQUE,
    Numero_Factura VARCHAR(60) NOT NULL,
    Fecha_Emision TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Estado VARCHAR(30) NOT NULL,
    FOREIGN KEY (Id_Venta) REFERENCES Venta(Id_Venta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Pago (
    Id_Pago INT PRIMARY KEY AUTO_INCREMENT,
    Id_Venta INT NOT NULL,
    Metodo_Pago VARCHAR(50) NOT NULL,
    Monto DECIMAL(12, 2) NOT NULL CHECK (Monto > 0),
    Estado VARCHAR(30) NOT NULL,
    Referencia VARCHAR(100),
    Fecha_Pago DATETIME,
    FOREIGN KEY (Id_Venta) REFERENCES Venta(Id_Venta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Movimiento_Inventario (
    Id_Movimiento INT PRIMARY KEY AUTO_INCREMENT,
    Id_Producto INT NOT NULL,
    Id_Usuario INT NOT NULL,
    Id_Reserva INT,
    Id_Pedido INT,
    Id_Venta INT,
    Tipo_Movimiento VARCHAR(30) NOT NULL,
    Cantidad INT NOT NULL CHECK (Cantidad > 0),
    Fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Motivo TEXT,
    FOREIGN KEY (Id_Producto) REFERENCES Producto(Id_Producto),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario),
    FOREIGN KEY (Id_Reserva) REFERENCES Reserva(Id_Reserva),
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido),
    FOREIGN KEY (Id_Venta) REFERENCES Venta(Id_Venta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Notificacion (
    Id_Notificacion INT PRIMARY KEY AUTO_INCREMENT,
    Id_Reserva INT,
    Id_Pedido INT,
    Tipo VARCHAR(30) NOT NULL,
    Mensaje TEXT NOT NULL,
    Fecha_Envio DATETIME,
    Estado VARCHAR(30) NOT NULL,
    FOREIGN KEY (Id_Reserva) REFERENCES Reserva(Id_Reserva),
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Verificacion_Producto (
    Id_Verificacion INT PRIMARY KEY AUTO_INCREMENT,
    Id_Usuario INT NOT NULL,
    Id_Producto INT NOT NULL,
    Resultado VARCHAR(30) NOT NULL,
    Fecha_Verificacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Observacion TEXT,
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario),
    FOREIGN KEY (Id_Producto) REFERENCES Producto(Id_Producto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Bitacora (
    Id_Bitacora INT PRIMARY KEY AUTO_INCREMENT,
    Id_Usuario INT NOT NULL,
    Accion VARCHAR(100) NOT NULL,
    Entidad_Afectada VARCHAR(100),
    Id_Registro_Afectado INT,
    Fecha_Hora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Descripcion TEXT,
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Historial_Pedido (
    Id_Historial INT PRIMARY KEY AUTO_INCREMENT,
    Id_Pedido INT NOT NULL,
    Id_Usuario INT,
    Estado_Anterior VARCHAR(30),
    Estado_Nuevo VARCHAR(30) NOT NULL,
    Fecha_Cambio TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Motivo TEXT,
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Sesion (
    Id_Sesion INT PRIMARY KEY AUTO_INCREMENT,
    Token_Hash VARCHAR(64) NOT NULL UNIQUE,
    Id_Usuario INT NOT NULL,
    Creada_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Expira_En DATETIME NOT NULL,
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Configuracion (
    Clave VARCHAR(128) PRIMARY KEY,
    Valor TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Favorito (
    Id_Usuario INT NOT NULL,
    Id_Producto INT NOT NULL,
    PRIMARY KEY (Id_Usuario, Id_Producto),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario) ON DELETE CASCADE,
    FOREIGN KEY (Id_Producto) REFERENCES Producto(Id_Producto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Preferencia_Usuario (
    Id_Usuario INT PRIMARY KEY,
    Actualizada_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Cobro_POS (
    Clave VARCHAR(128) NOT NULL,
    Id_Usuario INT NOT NULL,
    Huella VARCHAR(64) NOT NULL,
    Id_Pedido INT NOT NULL UNIQUE,
    PRIMARY KEY (Clave, Id_Usuario),
    FOREIGN KEY (Id_Usuario) REFERENCES Usuario(Id_Usuario),
    FOREIGN KEY (Id_Pedido) REFERENCES Pedido(Id_Pedido)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
