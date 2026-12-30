import Image from "next/image";
import type { Image as ImageT } from "@/lib/types";
import { mediaUrl } from "@/lib/format";
import { Container } from "@/components/ui/Container";
import { CmsLink } from "@/components/cms/CmsLink";
import { AnimatedHeadline } from "./AnimatedHeadline";

/**
 * Portada con foto a pantalla completa: el titular va arriba y el botón abajo, para dejar libre el
 * centro de la foto. Si es lo primero de la página, el encabezado flota transparente encima.
 */
export function PhotoHero({
  title,
  subtitle,
  image,
  cta,
  first = true,
  as: Title = "h1",
}: {
  title: string;
  subtitle?: string | null;
  image: ImageT;
  cta?: { label: string; href: string } | null;
  first?: boolean;
  as?: "h1" | "h2";
}) {
  return (
    <section
      {...(first ? { "data-hero-overlay": "" } : {})}
      className="relative isolate flex min-h-[min(94svh,64rem)] flex-col overflow-hidden bg-ink text-white"
    >
      <div className={`absolute inset-0 -z-10 ${first ? "settle" : ""}`}>
        <Image src={mediaUrl(image.path)} alt={image.alt} fill priority={first} sizes="(max-aspect-ratio: 1/1) 100vh, 100vw" className="object-cover" />
      </div>
      <div className="absolute inset-0 -z-10 bg-gradient-to-b from-black/70 via-black/10 via-45% to-black/70" />
      <Container className="flex flex-1 flex-col justify-between gap-10 pb-8 pt-28 sm:pb-12 sm:pt-32">
        <Title className="max-w-[16ch] font-display title-hero lg:max-w-none">
          <AnimatedHeadline text={title} />
        </Title>
        <div className="fade-up flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between" style={{ animationDelay: "350ms" }}>
          {subtitle ? <p className="max-w-md text-lg leading-snug sm:text-xl">{subtitle}</p> : <span />}
          {cta && (
            <CmsLink href={cta.href} className="inline-flex h-14 w-full shrink-0 items-center justify-center rounded-full bg-white px-9 text-base font-semibold text-black transition duration-[var(--motion-fast)] hover:bg-pop-1 active:scale-95 sm:w-auto">
              {cta.label}
            </CmsLink>
          )}
        </div>
      </Container>
    </section>
  );
}
