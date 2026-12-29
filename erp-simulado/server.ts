// ERP de mentira para probar la integración. Con FAIL_FIRST=2 rechaza los dos primeros intentos.
import { createServer } from "node:http";

type ErpOrder = { shop: string; external_id: string; total_cents: number };

const references = new Map<string, string>();
let failuresLeft = Number(process.env.FAIL_FIRST ?? 0);

const server = createServer(async (request, response) => {
  const reply = (status: number, body: Record<string, unknown>): void => {
    response.writeHead(status, { "Content-Type": "application/json" });
    response.end(JSON.stringify(body));
  };

  if (request.method !== "POST" || request.url !== "/orders") return reply(404, { error: "not_found" });

  let raw = "";
  for await (const chunk of request) raw += chunk;
  if (failuresLeft > 0) {
    failuresLeft--;
    return reply(503, { error: "unavailable" });
  }

  const key = request.headers["idempotency-key"];
  if (typeof key !== "string") return reply(400, { error: "missing_idempotency_key" });

  // La misma clave devuelve siempre la misma referencia: reenviar no duplica el pedido.
  let reference = references.get(key);
  if (!reference) {
    const order: ErpOrder = JSON.parse(raw);
    reference = `ERP-${String(references.size + 1).padStart(5, "0")}`;
    references.set(key, reference);
    console.log(`${reference} ${order.shop}/${order.external_id} ${order.total_cents} céntimos`);
  }
  reply(201, { reference });
});

server.listen(Number(process.env.PORT ?? 4000), "127.0.0.1");
