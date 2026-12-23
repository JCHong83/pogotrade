import { cn } from "@/lib/cn";

type Variant = "primary" | "secondary" | "ghost" | "danger";

const variants: Record<Variant, string> = {
  primary: "bg-foreground text-background hover:opacity-85",
  secondary: "border border-black/15 hover:bg-black/5 dark:border-white/20 dark:hover:bg-white/10",
  ghost: "hover:bg-black/5 dark:hover:bg-white/10",
  danger: "bg-red-600 text-white hover:bg-red-700",
};

/** Shared button styles, so links can look like buttons too. */
export function buttonClass(variant: Variant = "primary", className?: string) {
  return cn(
    // Mobile-first: full-width, 48px touch target; natural width from sm up.
    "inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl px-5 text-base font-medium transition disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto",
    variants[variant],
    className,
  );
}

export function Button({
  variant = "primary",
  loading = false,
  className,
  children,
  disabled,
  ...props
}: React.ComponentProps<"button"> & { variant?: Variant; loading?: boolean }) {
  return (
    <button className={buttonClass(variant, className)} disabled={disabled || loading} {...props}>
      {loading && (
        <span className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
      )}
      {children}
    </button>
  );
}
