import { useEffect, useRef, useState } from "react";

/** Address of a dialog of the site. The code is a step of the login and has no address of its own. */
export const pathOf = (modal, item) =>
  ({
    login: "/login",
    code: "/login",
    mine: "/tickets",
    ticket: "/tickets/" + item?.id,
    rebook: "/tickets/" + item?.id + "/move",
    cancel: "/tickets/" + item?.id + "/cancel",
  })[modal] || "/";

// After these steps "Back" must not return to a form that is already done.
const temporary = (path) => /^\/login$|\/(move|cancel)$/.test(path);

/**
 * Keeps the address bar in step with the open dialog. onVisit(path) opens the dialog of an address
 * after "Back", "Forward" or a direct link. history.state.trail lists the addresses from the main
 * page to the current one, so closing a dialog goes back and leaves no extra records.
 */
export function useAddress({ active, path, onVisit }) {
  const [visits, setVisits] = useState(0),
    // history.go() works later, the address is stale until popstate.
    moving = useRef(false),
    latest = useRef();
  latest.current = { path, onVisit, visits };

  function sync() {
    if (moving.current) return;
    const { path } = latest.current,
      trail = history.state?.trail ?? ["/"],
      last = trail.length - 1,
      known = trail.lastIndexOf(path);
    if (known === last) return;
    if (known >= 0) {
      moving.current = true;
      history.go(known - last);
    } else if (temporary(trail[last]))
      history.replaceState(
        { trail: [...trail.slice(0, last), path] },
        "",
        path + location.search,
      );
    else
      history.pushState(
        { trail: [...trail, path] },
        "",
        path + location.search,
      );
  }

  useEffect(() => {
    if (!active || visits) return;
    const query = new URLSearchParams(location.search),
      // Letters sent before had the link "/?cabinet=1".
      old = query.get("cabinet") === "1",
      wanted = old ? "/tickets" : location.pathname;
    query.delete("cabinet");
    // A direct link gets the main page under it, so "Back" stays on the site.
    if (old || !history.state?.trail)
      history.replaceState(
        { trail: ["/"] },
        "",
        "/" + (query.size ? "?" + query : ""),
      );
    if (wanted !== "/") onVisit(wanted);
    setVisits(1);
  }, [active]);
  useEffect(() => {
    if (visits) sync();
  }, [path, visits]);
  useEffect(() => {
    const visit = () => {
      if (moving.current) {
        moving.current = false;
        sync();
      } else if (latest.current.visits) {
        latest.current.onVisit(location.pathname);
        setVisits((n) => n + 1);
      }
    };
    addEventListener("popstate", visit);
    return () => removeEventListener("popstate", visit);
  }, []);
}
