import { sitemap } from "@/lib/sitemap";

export async function GET(_request: Request, { params }: RouteContext<"/sitemaps/[name]">) {
  const xml = await sitemap((await params).name);
  if (!xml) return new Response("Not found", { status: 404 });

  return new Response(xml, { headers: { "Content-Type": "application/xml; charset=utf-8" } });
}
