// Expo's standard Babel set-up, plus dropping web-only texts from the app's language files (see the plugin).
module.exports = function (api) {
  api.cache(true);
  return {
    presets: [require.resolve('babel-preset-expo', { paths: [require.resolve('expo')] })],
    plugins: [require('./scripts/babel-strip-locales')],
  };
};
