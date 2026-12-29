# pedidos-erp

Una tienda online vende algo y ese pedido tiene que acabar en el ERP, que es el programa donde la empresa lleva el stock y las facturas. Esta API en PHP hace de puente entre los dos, y se asegura de que cada pedido se cree una sola vez aunque la tienda avise dos veces o el ERP esté caído en ese momento.

Es un proyecto de práctica con datos inventados, hecho con Claude Code. Usa Slim y SQLite, y trae un ERP de mentira en TypeScript para poder probarlo entero.

## Qué pasa con un pedido

1. La tienda lo manda a `POST /webhooks/orders`. Un webhook es eso, una llamada que la tienda hace sola cuando hay una venta.
2. La API comprueba que el aviso viene de la tienda, revisa que las líneas sumen el total y guarda el pedido como `pending`.
3. `bin/sync.php`, que se programa con cron, envía al ERP los pedidos pendientes.
4. En `GET /orders/{id}` se ve cómo va: `pending`, `synced` o `failed`.

## Por qué está hecho así

### La API no espera al ERP

Guarda el pedido y contesta a la tienda. Si el ERP está caído, la venta ya está guardada y se envía después, aunque eso significa que tarda un poco en aparecer allí.

### Los avisos repetidos no duplican pedidos

Las tiendas suelen repetir un webhook cuando no reciben respuesta a tiempo. La tabla solo admite un pedido por tienda e identificador, así que el segundo aviso devuelve el pedido que ya existía. Si llega el mismo identificador con otro contenido, la API responde 409 porque no puede saber cuál es el bueno.

### Reintentar tampoco los duplica

Puede pasar que el ERP cree el pedido y la respuesta se pierda por el camino. Por eso cada envío lleva una clave de idempotencia, un identificador que no cambia entre intentos, y el ERP la usa para reconocer que ese pedido ya lo tiene. Solo funciona si el ERP respeta esa clave, como hace el simulado.

### Solo se reintenta lo que puede arreglarse solo

Un 503 suele ser temporal y se repite al cabo de 1, 2, 4 y 8 minutos. Un 400 quiere decir que el pedido está mal, y como repetirlo daría lo mismo, pasa a `failed`.

### El aviso va firmado

La tienda y la API comparten un secreto, y con él la tienda calcula una firma HMAC del mensaje. Si alguien cambia el pedido o no conoce el secreto, la firma no cuadra y la API responde 401.

Los importes se guardan en céntimos enteros para no arrastrar errores de redondeo.

## Cómo probarlo

Necesitas PHP 8.3 o posterior, Composer y Node 24.

```bash
composer install
composer test
```

Para ver el recorrido completo hacen falta tres terminales, todas con la variable `WEBHOOK_SECRET` definida (16 caracteres o más):

```bash
node erp-simulado/server.ts
php -S 127.0.0.1:8080 public/index.php
php bin/enviar-pedido-demo.php P-1001 && php bin/sync.php
```

Si arrancas el ERP con `FAIL_FIRST=1`, rechaza el primer intento. Espera un minuto, vuelve a ejecutar `php bin/sync.php` y verás cómo entra el pedido.

## Lo que falta para usarlo de verdad

- `GET /orders/{id}` no pide autenticación, así que no debería estar abierto a internet.
- Solo puede haber un proceso de sincronización a la vez. Con dos habría que bloquear cada pedido antes de enviarlo.
- Está probado con SQLite. Pasarlo a MariaDB pide cambiar la conexión y repetir las pruebas allí.
- Nadie recibe un aviso cuando un pedido acaba en `failed`.
