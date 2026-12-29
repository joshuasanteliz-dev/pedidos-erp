# pedidos-erp

Recibe pedidos de una tienda online por webhook y los sincroniza con un ERP. Está hecho en PHP con Slim y SQL. El ERP de prueba está escrito en TypeScript.

El caso que resuelve: la tienda avisa dos veces del mismo pedido, o el ERP está caído cuando entra la venta. El pedido debe llegar al ERP y crearse una sola vez.

## Cómo funciona

1. La tienda envía el pedido a `POST /webhooks/orders` con una firma HMAC.
2. La API comprueba la firma, valida las líneas y el total, y guarda el pedido como `pending`.
3. `bin/sync.php` envía los pendientes al ERP. Se programa con cron.
4. `GET /orders/{id}` muestra el estado: `pending`, `synced` o `failed`.

## Decisiones

- **Un aviso repetido no crea otro pedido.** La base de datos tiene una restricción única por tienda e identificador. Si llega el mismo identificador con otro contenido, la API responde 409.
- **La API no espera al ERP.** Guarda el pedido y responde. Así una caída del ERP no hace perder ventas, a cambio de que el pedido tarde un poco en aparecer allí.
- **Los reintentos usan la misma clave de idempotencia.** Si el ERP creó el pedido pero la respuesta se perdió, repetir el envío devuelve la misma referencia. Esto exige que el ERP respete la clave.
- **No todos los errores se reintentan.** Un 503 se repite tras 1, 2, 4 y 8 minutos. Un 400 pasa directamente a `failed`, porque repetirlo daría el mismo resultado.
- **Los importes van en céntimos enteros.**

## Probarlo

Requiere PHP 8.3 o posterior, Composer y Node 24.

```bash
composer install
composer test
```

Para verlo completo, en tres terminales con la variable `WEBHOOK_SECRET` definida (16 caracteres o más):

```bash
node erp-simulado/server.ts
php -S 127.0.0.1:8080 public/index.php
php bin/enviar-pedido-demo.php P-1001 && php bin/sync.php
```

Con `FAIL_FIRST=1` el ERP simulado rechaza el primer intento y se puede ver el reintento.

## Límites

- Usa SQLite. Para MariaDB hay que cambiar la conexión y probar el esquema allí.
- Está pensado para un solo proceso de sincronización. Con varios haría falta bloquear cada pedido antes de enviarlo.
- `GET /orders/{id}` no tiene autenticación, así que no debe exponerse a internet tal como está.

Proyecto de práctica con datos inventados, desarrollado con Claude Code.
