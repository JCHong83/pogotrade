import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";

export default function NotFound() {
  const t = useTranslations("NotFound");

  return (
    <section className="mx-auto flex w-full max-w-4xl flex-1 flex-col items-start justify-center gap-4 px-6 py-24">
      <h1 className="text-3xl font-semibold">{t("title")}</h1>
      <Link href="/" className="underline underline-offset-4">
        {t("back")}
      </Link>
    </section>
  );
}
