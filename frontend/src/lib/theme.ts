// Light and dark themes: the choice is kept in this browser only (localStorage,
// set when someone presses the theme toggle). Without a choice, the system setting decides.

export type Theme = "light" | "dark";

export const THEME_KEY = "sogdan-theme";

const DARK_QUERY = "(prefers-color-scheme: dark)";

/** Inline in <head>: sets data-theme on <html> before the first paint. */
export const themeScript = `(function(){try{var t=localStorage.getItem(${JSON.stringify(THEME_KEY)});if(t!=="light"&&t!=="dark")t=matchMedia(${JSON.stringify(DARK_QUERY)}).matches?"dark":"light";document.documentElement.setAttribute("data-theme",t)}catch(e){}})()`;

export function savedTheme(): Theme | null {
  try {
    const value = localStorage.getItem(THEME_KEY);
    return value === "light" || value === "dark" ? value : null;
  } catch {
    return null;
  }
}

export function systemTheme(): Theme {
  return window.matchMedia(DARK_QUERY).matches ? "dark" : "light";
}

export function applyTheme(theme: Theme) {
  document.documentElement.setAttribute("data-theme", theme);
}

export function saveTheme(theme: Theme) {
  applyTheme(theme);
  try {
    localStorage.setItem(THEME_KEY, theme);
  } catch {
    // Private mode or storage switched off: the theme still applies to this page.
  }
}

/** Follows the system setting while no choice is saved. Returns the cleanup. */
export function followSystemTheme(): () => void {
  const query = window.matchMedia(DARK_QUERY);
  const update = () => {
    if (!savedTheme()) applyTheme(systemTheme());
  };
  query.addEventListener("change", update);
  return () => query.removeEventListener("change", update);
}
