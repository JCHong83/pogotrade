import { notFound } from "next/navigation";

// Never renders a page of its own (it always throws notFound), so there is
// nothing for the instant-navigation check to validate.
export const instant = false;

// Catch-all so unknown paths render the localized not-found page.
export default function CatchAllPage() {
  notFound();
}
