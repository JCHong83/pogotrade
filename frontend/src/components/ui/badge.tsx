import { cn } from "@/lib/cn";

export function Badge({
  tone = "neutral",
  children,
  className,
}: {
  tone?: "neutral" | "success" | "warning" | "danger";
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <span
      className={cn(
        "inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium",
        tone === "neutral" && "bg-black/5 dark:bg-white/10",
        tone === "success" && "bg-green-600/10 text-green-800 dark:text-green-300",
        tone === "warning" && "bg-amber-500/15 text-amber-800 dark:text-amber-300",
        tone === "danger" && "bg-red-600/10 text-red-800 dark:text-red-300",
        className,
      )}
    >
      {children}
    </span>
  );
}
