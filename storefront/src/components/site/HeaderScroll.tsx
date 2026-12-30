"use client";

import { useEffect, useRef } from "react";

/** Marca el encabezado con data-scrolled al bajar: sobre una foto de portada deja de ser transparente. */
export function HeaderScroll() {
  const ref = useRef<HTMLSpanElement>(null);

  useEffect(() => {
    const header = ref.current?.closest("header");
    if (!header) return;
    const update = () => header.toggleAttribute("data-scrolled", window.scrollY > 60);
    update();
    window.addEventListener("scroll", update, { passive: true });
    return () => window.removeEventListener("scroll", update);
  }, []);

  return <span ref={ref} hidden />;
}
