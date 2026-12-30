import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Salida autocontenida para la imagen Docker de producción
  output: "standalone",
  poweredByHeader: false,
  // Metadatos (título, descripción, canonical) siempre en el <head>, para cualquier buscador o red social
  htmlLimitedBots: /.*/,
  images: {
    // Las imágenes del catálogo se sirven desde /media (proxy a Laravel) y se optimizan aquí
    localPatterns: [{ pathname: "/media/**" }],
    formats: ["image/avif", "image/webp"],
    deviceSizes: [360, 480, 640, 828, 1080, 1280, 1600, 2000],
    minimumCacheTTL: 86400,
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          { key: "X-Frame-Options", value: "SAMEORIGIN" },
          // Fase 13. Sin form-action: el pago envía un formulario a la pasarela, que luego redirige al banco.
          // Sin script-src: exigir nonces dejaría todas las páginas sin caché (ver docs/seguridad/revision-owasp.md).
          {
            key: "Content-Security-Policy",
            value:
              "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com",
          },
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), usb=(), interest-cohort=()" },
          { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
          // Los navegadores solo la respetan por HTTPS; por HTTP (desarrollo) no tiene efecto
          ...(process.env.NODE_ENV === "production"
            ? [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }]
            : []),
        ],
      },
    ];
  },
};

export default nextConfig;
