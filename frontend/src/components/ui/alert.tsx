import { cn } from "@/lib/cn";

export function Alert({
  tone = "info",
  children,
}: {
  tone?: "info" | "success" | "error";
  children: React.ReactNode;
}) {
  return (
    <div
      role={tone === "error" ? "alert" : "status"}
      className={cn(
        "rounded-xl border px-4 py-3 text-sm",
        tone === "info" && "border-black/10 bg-black/[.03] dark:border-white/15 dark:bg-white/5",
        tone === "success" &&
          "border-green-600/30 bg-green-600/10 text-green-800 dark:text-green-300",
        tone === "error" && "border-red-600/30 bg-red-600/10 text-red-800 dark:text-red-300",
      )}
    >
      {children}
    </div>
  );
}
