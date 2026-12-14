/**
 * P2a code editor (CodeMirror 6), in its own chunk: downloaded only when a coding job opens (110 KB budget).
 * Syntax colours, line numbers, auto-indent, bracket matching, undo; a marker on the line the coach points at;
 * Ctrl/Cmd+Enter runs the checks. `insert` serves the phone key bar.
 */
import { useEffect, useImperativeHandle, useRef, type Ref } from 'react';
import { Compartment, EditorState, StateEffect, StateField, type Extension } from '@codemirror/state';
import { Decoration, EditorView, keymap, lineNumbers, highlightActiveLine, drawSelection, type DecorationSet } from '@codemirror/view';
import { defaultKeymap, history, historyKeymap, indentWithTab } from '@codemirror/commands';
import { bracketMatching, indentOnInput, indentUnit, syntaxHighlighting, HighlightStyle, StreamLanguage } from '@codemirror/language';
// The light JavaScript mode (no autocompletion or linting: learners type the code themselves), to stay in budget.
// P2c: each language's highlighting loads with the first job in that language (the editor chunk stays small).
const MODES = {
  javascript: () => import('@codemirror/legacy-modes/mode/javascript').then((m) => m.javascript),
  python: () => import('@codemirror/legacy-modes/mode/python').then((m) => m.python),
  cpp: () => import('@codemirror/legacy-modes/mode/clike').then((m) => m.cpp),
};
import { tags as t } from '@lezer/highlight';

export interface EditorHandle { insert: (text: string) => void; focus: () => void }

const setMark = StateEffect.define<number | null>();
const markLine = Decoration.line({ class: 'cm-wb-mark' });
const marks = StateField.define<DecorationSet>({
  create: () => Decoration.none,
  update(deco, tr) {
    let d = deco.map(tr.changes);
    for (const e of tr.effects) {
      if (!e.is(setMark)) continue;
      const n = e.value;
      d = n !== null && n >= 1 && n <= tr.state.doc.lines ? Decoration.set([markLine.range(tr.state.doc.line(n).from)]) : Decoration.none;
    }
    // Typing clears the marker: the learner is working on it.
    return tr.docChanged ? Decoration.none : d;
  },
  provide: (f) => EditorView.decorations.from(f),
});

const style = HighlightStyle.define([
  { tag: [t.keyword, t.controlKeyword, t.definitionKeyword, t.moduleKeyword, t.operatorKeyword], color: '#c49bff' },
  { tag: [t.string, t.special(t.string), t.regexp], color: '#8fe3b0' },
  { tag: [t.number, t.bool, t.null], color: '#ffb86b' },
  { tag: [t.function(t.variableName), t.function(t.propertyName)], color: '#7cc7ff' },
  { tag: t.comment, color: '#6e76a6', fontStyle: 'italic' },
  { tag: [t.operator, t.compareOperator, t.arithmeticOperator, t.logicOperator], color: '#ff8fa3' },
  { tag: [t.variableName, t.propertyName], color: '#e6e8f5' },
]);

const theme = EditorView.theme({
  '&': { color: '#e6e8f5', backgroundColor: '#0f1226', height: '100%', fontSize: '14px' },
  '.cm-scroller': { fontFamily: "'JetBrains Mono', SFMono-Regular, Menlo, Consolas, monospace", lineHeight: '1.65' },
  '.cm-content': { caretColor: '#ffffff', padding: '12px 0' },
  '.cm-gutters': { backgroundColor: '#0f1226', color: '#4b527e', border: 'none' },
  '.cm-activeLine': { backgroundColor: 'rgb(255 255 255 / 0.04)' },
  '.cm-activeLineGutter': { backgroundColor: 'transparent', color: '#9aa1cc' },
  '&.cm-focused .cm-selectionBackground, .cm-selectionBackground': { backgroundColor: 'rgb(138 133 255 / 0.35) !important' },
  '.cm-cursor': { borderLeftColor: '#ffffff' },
  '.cm-matchingBracket': { backgroundColor: 'rgb(138 133 255 / 0.3)', outline: 'none' },
  '.cm-wb-mark': { backgroundColor: 'rgb(255 90 110 / 0.13)', boxShadow: 'inset 3px 0 #ff5a6e' },
  '&.cm-focused': { outline: 'none' },
}, { dark: true });

const highlight = new Compartment();

export default function Editor({ value, onChange, onRun, mark, label, language = 'javascript', ref }: {
  value: string; onChange: (v: string) => void; onRun: () => void; mark: number | null; label: string; language?: 'javascript' | 'python' | 'cpp'; ref?: Ref<EditorHandle>;
}) {
  const host = useRef<HTMLDivElement>(null);
  const view = useRef<EditorView | null>(null);
  const latest = useRef({ onChange, onRun });
  latest.current = { onChange, onRun };

  useEffect(() => {
    const extensions: Extension[] = [
      lineNumbers(), highlightActiveLine(), drawSelection(), history(), indentOnInput(), bracketMatching(),
      syntaxHighlighting(style), highlight.of([]), indentUnit.of(language === 'python' ? '    ' : '  '), marks, theme,
      keymap.of([{ key: 'Mod-Enter', run: () => { latest.current.onRun(); return true; } }, indentWithTab, ...defaultKeymap, ...historyKeymap]),
      EditorView.updateListener.of((u) => { if (u.docChanged) latest.current.onChange(u.state.doc.toString()); }),
      EditorView.contentAttributes.of({ 'aria-label': label, autocapitalize: 'off', autocorrect: 'off', spellcheck: 'false' }),
    ];
    const v = new EditorView({ state: EditorState.create({ doc: value, extensions }), parent: host.current! });
    view.current = v;
    return () => { v.destroy(); view.current = null; };
    // The editor owns its text after the first render; a new job remounts it (keyed by the parent).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    let live = true;
    void MODES[language]().then((mode) => { if (live) view.current?.dispatch({ effects: highlight.reconfigure(StreamLanguage.define(mode)) }); });
    return () => { live = false; };
  }, [language]);

  useEffect(() => { view.current?.dispatch({ effects: setMark.of(mark) }); }, [mark]);

  useImperativeHandle(ref, () => ({
    insert: (text: string) => {
      const v = view.current;
      if (!v) return;
      const { from, to } = v.state.selection.main;
      v.dispatch({ changes: { from, to, insert: text }, selection: { anchor: from + text.length } });
      v.focus();
    },
    focus: () => view.current?.focus(),
  }), []);

  return <div ref={host} className="h-full min-h-[260px] min-w-0 overflow-hidden" data-obj="code" />;
}
