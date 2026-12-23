import type { LogoUrls } from "@/lib/types";
import { cn } from "@/lib/cn";
import { RemoteImage } from "@/components/ui/remote-image";

export function CompanyLogo({
  logo,
  name,
  className,
}: {
  logo: LogoUrls;
  name: string;
  className?: string;
}) {
  return (
    <div
      className={cn(
        "flex shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-black/10 bg-black/[.03] font-semibold dark:border-white/15 dark:bg-white/5",
        className,
      )}
    >
      {logo ? (
        <RemoteImage src={logo.lg} alt={name} className="size-full object-cover" />
      ) : (
        <span aria-hidden>{initial(name)}</span>
      )}
    </div>
  );
}

/**
 * The first letter or digit of the name, skipping Korean legal-form markers
 * like "(주)" and "주식회사" ("(주)한빛전자" → "한").
 */
function initial(name: string) {
  const bare = name.replace(/^\s*[(（][^)）]*[)）]\s*/, "").replace(/^주식회사\s*/, "");
  return (/[\p{L}\p{N}]/u.exec(bare)?.[0] ?? name.slice(0, 1)).toUpperCase();
}
