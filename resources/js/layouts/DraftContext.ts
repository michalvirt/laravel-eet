import { createContext, useContext, useEffect } from 'react';

export const DraftContext = createContext<(unsaved: boolean) => void>(() => undefined);

/** Tells the layout that leaving this screen for another company would lose input. */
export function useUnsavedDraft(unsaved: boolean) {
    const report = useContext(DraftContext);

    useEffect(() => {
        report(unsaved);

        return () => report(false);
    }, [report, unsaved]);
}
