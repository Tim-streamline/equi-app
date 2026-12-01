import { useEffect, useState } from 'react';
import { AppState } from 'react-native';

export function useEvaluationClock(expiresAt?: string, countdown = false) {
  const [now, setNow] = useState(Date.now);

  useEffect(() => {
    const expires = Date.parse(expiresAt ?? '');
    if (!Number.isFinite(expires)) return;
    let timer: ReturnType<typeof setTimeout>;
    const update = () => {
      clearTimeout(timer);
      const current = Date.now();
      setNow(current);
      const remaining = expires - current;
      if (remaining > 0) timer = setTimeout(update, Math.min(remaining, countdown ? 30_000 : 2_147_483_647));
    };
    update();
    const listener = AppState.addEventListener('change', state => {
      if (state === 'active') update();
    });
    return () => {
      clearTimeout(timer);
      listener.remove();
    };
  }, [expiresAt, countdown]);

  return now;
}
