import { CmsLink } from "@/components/cms/CmsLink";

/** Título de sección con enlace opcional a la derecha. */
export function SectionHeading({ title, href, linkLabel = "Ver todo", children }: { title: string; href?: string; linkLabel?: string; children?: React.ReactNode }) {
  return (
    <div data-reveal className="mb-7 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 sm:mb-10">
      <div>
        <h2 className="font-display title-2">{title}</h2>
        {children}
      </div>
      {href && (
        <CmsLink href={href} className="shrink-0 border-b border-current pb-0.5 text-sm font-medium transition-opacity hover:opacity-60">
          {linkLabel}
        </CmsLink>
      )}
    </div>
  );
}
