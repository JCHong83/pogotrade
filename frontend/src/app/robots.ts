import type { MetadataRoute } from "next";
import { SITE_URL } from "@/lib/site";

// Private pages also send noindex; disallowing them saves crawl budget.
export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: ["/api/", "/sanctum/", "/*/manage/", "/*/inbox", "/*/onboarding", "/*/claim/"],
    },
    sitemap: `${SITE_URL}/sitemap.xml`,
  };
}
