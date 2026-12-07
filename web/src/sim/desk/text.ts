import { createContext, useContext } from 'react';
import { DESK_WORDS, type DeskText } from '@simuwork/core';

/** The desk's own words are passed in (the web page from its language files, the app's offline view from the app). */
export const DeskTextCtx = createContext<DeskText>(Object.fromEntries(DESK_WORDS.map((w) => [w, w])) as DeskText);
export const useDeskText = () => useContext(DeskTextCtx);
