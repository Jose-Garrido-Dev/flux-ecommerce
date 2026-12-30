import Link from "next/link";

type Variant = "primary" | "secondary" | "ghost";

const base =
  "inline-flex items-center justify-center gap-2 rounded-[var(--radius-pill)] px-6 py-3 text-sm font-semibold transition duration-[var(--motion-fast)] active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50";

const variants: Record<Variant, string> = {
  primary: "bg-accent text-accent-fg enabled:hover:bg-pop-1 enabled:hover:text-ink [a&]:hover:bg-pop-1 [a&]:hover:text-ink",
  secondary: "border border-fg/80 text-fg hover:bg-fg hover:text-bg",
  ghost: "text-fg underline-offset-4 hover:underline px-0 py-1",
};

export function buttonClass(variant: Variant = "primary", extra = "") {
  return `${base} ${variants[variant]} ${extra}`;
}

export function ButtonLink({
  href,
  variant = "primary",
  className = "",
  children,
}: {
  href: string;
  variant?: Variant;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <Link href={href} className={buttonClass(variant, className)}>
      {children}
    </Link>
  );
}
