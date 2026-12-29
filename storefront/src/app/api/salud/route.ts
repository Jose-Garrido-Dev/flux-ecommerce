import { NextResponse } from "next/server";

/**
 * Chequeo de salud del proceso de la tienda (no consulta la API del backend).
 * Lo usa Docker para saber cuándo un contenedor nuevo puede recibir visitas.
 */
export const dynamic = "force-dynamic";

export function GET() {
  return NextResponse.json({ status: "ok" }, { headers: { "Cache-Control": "no-store" } });
}
