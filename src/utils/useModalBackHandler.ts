import { useEffect, useRef } from 'react';

// Every admin drill-down screen (Property Editor, Project Editor, Banner
// Editor, Blog Editor, Media preview, etc.) used a plain boolean/id piece of
// state to decide whether it was open — with no browser-history entry for
// it. The very first browser BACK press after opening one of these had
// nothing in-app to pop to, so it fell through to whatever page existed
// before the admin tab was opened — on mobile that's frequently "leave the
// site" or "phone home screen", which is exactly what was reported.
//
// This hook is the one fix applied everywhere: call it with the drill-down's
// existing open/visible boolean and its existing close handler. It pushes a
// history entry the moment the screen opens, and calls the close handler
// when BACK is pressed while it's open — Save/Cancel/X still work exactly
// as before, this only adds BACK support on top.
//
// Screens can lie on top of each other (blog editor > photo picker): BACK
// closes only the top one, and closing the top one with X never closes the
// screen under it.
const open: Array<{ close: () => void }> = [];
let ownBackUntil = 0; // our own history.back() after X / Save is not a BACK press

if (typeof window !== 'undefined') {
  window.addEventListener('popstate', () => {
    if (Date.now() < ownBackUntil) { ownBackUntil = 0; return; }
    open.pop()?.close();
  });
}

export function useModalBackHandler(isOpen: boolean, onClose: () => void) {
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;

  useEffect(() => {
    if (!isOpen) return;
    const me = { close: () => onCloseRef.current() };
    open.push(me);
    try { window.history.pushState({ ...(window.history.state || {}), adminModal: true }, ''); } catch {}
    return () => {
      const at = open.indexOf(me);
      if (at < 0) return; // closed by BACK: its history entry is already gone
      open.splice(at, 1);
      try {
        if (window.history.state?.adminModal) { ownBackUntil = Date.now() + 700; window.history.back(); }
      } catch {}
    };
  }, [isOpen]);
}
