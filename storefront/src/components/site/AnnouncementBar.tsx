/** Mensajes configurados en el panel (Configuración → Datos del negocio → Barra de anuncios). */
export function AnnouncementBar({ messages }: { messages: string[] }) {
  if (messages.length === 0) return null;
  // En pantallas angostas corren como cinta; en las anchas se leen quietos
  const loop = Array.from({ length: Math.max(2, Math.ceil(6 / messages.length)) }, () => messages).flat();

  return (
    <aside aria-label="Anuncios" className="relative z-10 overflow-hidden bg-ink text-[0.8rem] font-medium text-ink-fg">
      <p className="sr-only">{messages.join(". ")}</p>
      <ul aria-hidden className="mx-auto hidden max-w-[92rem] items-center justify-center gap-12 px-10 py-2.5 lg:flex">
        {messages.slice(0, 4).map((m) => (
          <li key={m} className="truncate">{m}</li>
        ))}
      </ul>
      <div aria-hidden className="marquee-wrap lg:hidden">
        <div className="marquee py-2.5" style={{ "--marquee-duration": `${loop.length * 6}s` } as React.CSSProperties}>
          {[0, 1].map((half) => (
            <div key={half} className="flex shrink-0">
              {loop.map((m, i) => (
                <span key={`${half}-${i}`} className="px-6">
                  {m}
                </span>
              ))}
            </div>
          ))}
        </div>
      </div>
    </aside>
  );
}
