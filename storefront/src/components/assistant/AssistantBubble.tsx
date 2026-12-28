"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { bff } from "@/lib/client-api";
import { formatMoney } from "@/lib/format";
import type { AssistantConfig, AssistantReply, ProductCard } from "@/lib/types";

type Msg = { role: "user" | "assistant"; text: string; products?: ProductCard[]; error?: boolean };

/**
 * Asistente de compradores (Fase 12). Solo consulta catálogo, envíos, medios de pago y el estado
 * del pedido propio; no compra ni cambia nada. El token de la conversación vive en una cookie httpOnly.
 */
export function AssistantBubble({ config, raised }: { config: AssistantConfig; raised: boolean }) {
  const pathname = usePathname() ?? "/";
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<Msg[]>([{ role: "assistant", text: config.welcome_message }]);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const listRef = useRef<HTMLDivElement>(null);
  const inputRef = useRef<HTMLTextAreaElement>(null);

  useEffect(() => {
    listRef.current?.scrollTo({ top: listRef.current.scrollHeight, behavior: "smooth" });
  }, [messages, busy]);
  useEffect(() => {
    if (open) inputRef.current?.focus();
  }, [open]);

  if (["/checkout", "/pago", "/vista-previa"].some((p) => pathname.startsWith(p))) return null;

  // Desde el enlace privado de un pedido, el asistente puede consultar ese pedido
  const orderToken = pathname.match(/^\/pedido\/([A-Za-z0-9_-]{20,100})/)?.[1];

  const send = async (e?: React.FormEvent) => {
    e?.preventDefault();
    const message = text.trim();
    if (!message || busy) return;
    setText("");
    setMessages((m) => [...m, { role: "user", text: message }]);
    setBusy(true);
    const res = await bff<AssistantReply>("assistant/messages", {
      method: "POST",
      body: { message, ...(orderToken ? { order_token: orderToken } : {}) },
    });
    setBusy(false);
    if (res.ok && res.data) {
      const data = res.data;
      setMessages((m) => [...m, { role: "assistant", text: data.reply, products: data.products }]);
    } else {
      setMessages((m) => [
        ...m,
        { role: "assistant", error: true, text: res.errors.message ?? res.message ?? "No pude responder. Inténtalo de nuevo en un momento." },
      ]);
    }
  };

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        aria-controls="asistente"
        aria-label={open ? `Cerrar ${config.name}` : `Abrir ${config.name}`}
        className={`fixed right-5 z-40 flex h-14 items-center gap-2 rounded-full bg-fg px-4 text-sm font-semibold text-bg shadow-lg transition-transform hover:scale-105 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 ${raised ? "bottom-24" : "bottom-5"}`}
      >
        <svg aria-hidden viewBox="0 0 24 24" className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth="1.6">
          <path strokeLinecap="round" strokeLinejoin="round" d="M8.6 15.4 4 20V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v7.4a2 2 0 0 1-2 2H8.6Z" />
          <path strokeLinecap="round" d="M8.5 9.5h7M8.5 12.5h4" />
        </svg>
        <span className="hidden sm:inline">{open ? "Cerrar" : config.name}</span>
      </button>

      {open && (
        <section
          id="asistente"
          aria-label={config.name}
          className={`fixed right-3 z-40 flex max-h-[70dvh] w-[calc(100vw-1.5rem)] max-w-sm flex-col overflow-hidden rounded-[var(--radius)] border border-border bg-bg text-fg shadow-2xl sm:right-5 ${raised ? "bottom-40" : "bottom-24"}`}
        >
          <header className="flex items-center justify-between border-b border-border px-4 py-3">
            <div>
              <p className="font-display text-lg leading-tight">{config.name}</p>
              <p className="text-xs text-muted">Respuestas automáticas · puede equivocarse</p>
            </div>
            <button type="button" onClick={() => setOpen(false)} aria-label="Cerrar" className="flex h-9 w-9 items-center justify-center rounded-full hover:bg-subtle">
              <span aria-hidden>×</span>
            </button>
          </header>

          <div ref={listRef} className="flex-1 space-y-3 overflow-y-auto px-4 py-4" aria-live="polite">
            {messages.map((m, i) => (
              <div key={i} className={m.role === "user" ? "flex justify-end" : "flex flex-col items-start gap-2"}>
                <p
                  className={`max-w-[85%] whitespace-pre-line rounded-2xl px-3 py-2 text-sm ${
                    m.role === "user" ? "bg-fg text-bg" : m.error ? "border border-sale/40 bg-sale/10 text-sale" : "bg-subtle"
                  }`}
                >
                  <RichText text={m.text} />
                </p>
                {m.products && m.products.length > 0 && (
                  <ul className="w-full space-y-2">
                    {m.products.map((p) => (
                      <li key={p.slug}>
                        <Link href={`/producto/${p.slug}`} className="flex items-center justify-between gap-3 rounded-xl border border-border px-3 py-2 text-sm hover:bg-subtle">
                          <span className="line-clamp-1">{p.name}</span>
                          {p.price && <span className="shrink-0 tabular-nums text-muted">{formatMoney(p.price.amount)}</span>}
                        </Link>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            ))}
            {busy && <p className="text-sm text-muted">Escribiendo…</p>}
          </div>

          <form onSubmit={send} className="flex items-end gap-2 border-t border-border p-3">
            <label htmlFor="asistente-mensaje" className="sr-only">
              Escribe tu pregunta
            </label>
            <textarea
              id="asistente-mensaje"
              ref={inputRef}
              rows={1}
              value={text}
              maxLength={config.max_message_chars}
              onChange={(e) => setText(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter" && !e.shiftKey) {
                  e.preventDefault();
                  void send();
                }
              }}
              placeholder="Escribe tu pregunta"
              className="max-h-28 min-h-10 flex-1 resize-none rounded-xl border border-border bg-bg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fg/30"
            />
            <button
              type="submit"
              disabled={busy || !text.trim()}
              className="h-10 rounded-xl bg-fg px-4 text-sm font-semibold text-bg disabled:opacity-40"
            >
              Enviar
            </button>
          </form>
        </section>
      )}
    </>
  );
}

/** Texto plano con las direcciones /producto/... convertidas en enlaces de la tienda. */
function RichText({ text }: { text: string }) {
  const parts = text.split(/(\/producto\/[a-z0-9-]+)/g);
  return (
    <>
      {parts.map((part, i) =>
        /^\/producto\/[a-z0-9-]+$/.test(part) ? (
          <Link key={i} href={part} className="underline underline-offset-2">
            {part}
          </Link>
        ) : (
          <span key={i}>{part}</span>
        ),
      )}
    </>
  );
}
