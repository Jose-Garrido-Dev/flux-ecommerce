// Prueba de carga de la tienda (Fase 14) con k6: https://k6.io (se corre con la imagen grafana/k6).
//
// Simula visitantes que entran a la portada, recorren el catálogo, abren productos y agregan
// al carrito. Mide la tienda (Next.js, puerto 3000) y la API del backend (puerto 8000).
//
// Uso (desde la raíz del proyecto, con la instalación de producción corriendo):
//   docker run --rm --network host -v "$PWD/infra/carga:/carga" \
//     -e TIENDA=http://127.0.0.1:3000 -e API=http://127.0.0.1:8000 -e CLAVE_TIENDA="$REVALIDATE_SECRET" \
//     grafana/k6 run /carga/tienda.js
//
// CLAVE_TIENDA es el REVALIDATE_SECRET del .env: la API trata esas consultas como si vinieran del
// servidor de la tienda (sin límite por IP), igual que en producción.
// Ver resultados y metas en docs/rendimiento/prueba-de-carga.md.
import http from "k6/http";
import { check, group, sleep } from "k6";

const TIENDA = __ENV.TIENDA || "http://127.0.0.1:3000";
const API = (__ENV.API || "http://127.0.0.1:8000") + "/api/storefront/v1";
const CLAVE = __ENV.CLAVE_TIENDA || "";
const MAX_VU = Number(__ENV.MAX_VU || 40);

export const options = {
  scenarios: {
    visitantes: {
      executor: "ramping-vus",
      startVUs: 0,
      stages: [
        { duration: "30s", target: Math.ceil(MAX_VU / 2) },
        { duration: "1m", target: Math.ceil(MAX_VU / 2) },
        { duration: "30s", target: MAX_VU },
        { duration: "1m", target: MAX_VU },
        { duration: "15s", target: 0 },
      ],
      gracefulRampDown: "10s",
    },
  },
  thresholds: {
    // Metas de la Fase 14 (docs/rendimiento/prueba-de-carga.md)
    http_req_failed: ["rate<0.01"],
    "http_req_duration{tipo:api}": ["p(95)<800"],
    "http_req_duration{tipo:pagina}": ["p(95)<1500"],
    checks: ["rate>0.99"],
    // Una línea por pantalla y consulta, para ver en el resumen cuál es la más lenta
    ...Object.fromEntries(
      ["portada", "catálogo", "producto", "api portada", "api listado", "api listado por categoría",
        "api producto", "api agregar al carrito", "api ver carrito"]
        .map((n) => [`http_req_duration{name:${n}}`, [n.startsWith("api") ? "p(95)<800" : "p(95)<1500"]]),
    ),
  },
  summaryTrendStats: ["avg", "med", "p(90)", "p(95)", "p(99)", "max"],
};

const apiHeaders = { Accept: "application/json", "X-Flux-Storefront-Key": CLAVE };

function api(path, nombre) {
  return http.get(API + path, { headers: apiHeaders, tags: { tipo: "api", name: nombre } });
}

function pagina(path, nombre) {
  return http.get(TIENDA + path, { tags: { tipo: "pagina", name: nombre } });
}

export function setup() {
  const res = http.get(API + "/catalog/products?per_page=48", { headers: apiHeaders });
  const productos = (res.json("data") || []).map((p) => p.slug).filter(Boolean);
  const cats = http.get(API + "/catalog/categories", { headers: apiHeaders });
  const categorias = ((cats.json("data") || [])).map((c) => c.slug).filter(Boolean);
  if (productos.length === 0) {
    throw new Error("El catálogo está vacío: la prueba de carga necesita productos.");
  }
  return { productos, categorias };
}

function alAzar(lista) {
  return lista[Math.floor(Math.random() * lista.length)];
}

export default function (datos) {
  group("portada", () => {
    check(pagina("/", "portada"), { "portada 200": (r) => r.status === 200 });
    check(api("/home", "api portada"), { "api portada 200": (r) => r.status === 200 });
  });
  sleep(1);

  group("catálogo", () => {
    check(pagina("/catalogo", "catálogo"), { "catálogo 200": (r) => r.status === 200 });
    const pag = 1 + Math.floor(Math.random() * 2);
    check(api(`/catalog/products?page=${pag}&sort=newest`, "api listado"), { "api listado 200": (r) => r.status === 200 });
    if (datos.categorias.length > 0) {
      const cat = alAzar(datos.categorias);
      check(api(`/catalog/products?category=${cat}`, "api listado por categoría"), { "api categoría 200": (r) => r.status === 200 });
    }
  });
  sleep(1);

  let sku = null;
  group("producto", () => {
    const slug = alAzar(datos.productos);
    check(pagina(`/producto/${slug}`, "producto"), { "producto 200": (r) => r.status === 200 });
    const r = api(`/catalog/products/${slug}`, "api producto");
    check(r, { "api producto 200": (x) => x.status === 200 });
    const variantes = (r.status === 200 && r.json("data.variants")) || [];
    const disponible = variantes.find((v) => v.stock && v.stock.availability !== "out_of_stock");
    sku = disponible ? disponible.sku : null;
  });
  sleep(1);

  // Uno de cada tres visitantes agrega al carrito
  if (sku && Math.random() < 0.34) {
    group("carrito", () => {
      const add = http.post(API + "/cart/items", JSON.stringify({ sku, quantity: 1 }), {
        headers: { ...apiHeaders, "Content-Type": "application/json" },
        tags: { tipo: "api", name: "api agregar al carrito" },
      });
      check(add, { "agregar 201": (r) => r.status === 201 });
      const token = add.status === 201 ? add.json("token") : null;
      if (token) {
        const cart = http.get(API + "/cart", { headers: { ...apiHeaders, "X-Cart-Token": token }, tags: { tipo: "api", name: "api ver carrito" } });
        check(cart, { "carrito 200": (r) => r.status === 200 });
      }
    });
  }
  sleep(1 + Math.random() * 2);
}
