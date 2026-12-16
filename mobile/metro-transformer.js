// The phone app never shows HQ's studios, so their text (the "hq" and "hqcode" parts of each language, see
// packages/core/src/locales/parts.ts) is left out of the app bundle: smaller and faster to start (16 Dec 2026).
const { getDefaultConfig } = require('expo/metro-config');

const upstream = require(getDefaultConfig(__dirname).transformer.babelTransformerPath);

const HQ = ['cs', 'ls', 'ss', 'ap', 'pb', 'rq', 'set', 'hr', 'hs', 'bd', 'pt', 'tph', 'svr', 'hqt', 'cw', 'pilot', 'launch', 'st', 'r2', 'pstat', 'cj', 'cv', 'rd', 'tpx', 'dif', 'hp'];
const LINE = new RegExp(`^\\s*'(?:${HQ.join('|')})\\.[^']*':.*,\\s*$`);
const LOCALE = /packages[\\/]core[\\/]src[\\/]locales[\\/](en|zu|xh|af)\.ts$/;

module.exports.transform = function transform(props) {
  if (LOCALE.test(props.filename)) {
    props = { ...props, src: props.src.split('\n').filter((l) => !LINE.test(l)).join('\n') };
  }
  return upstream.transform(props);
};
module.exports.HQ_PREFIXES = HQ;
