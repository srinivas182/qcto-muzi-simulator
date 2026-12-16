// Metro must see packages/core (shared foundations), which is linked from ../packages.
const { getDefaultConfig } = require('expo/metro-config');
const path = require('path');

const config = getDefaultConfig(__dirname);
config.watchFolders = [path.resolve(__dirname, '../packages')];
config.resolver.nodeModulesPaths = [path.resolve(__dirname, 'node_modules')];
// HQ-only text stays out of the phone bundle (metro-transformer.js).
config.transformer.babelTransformerPath = require.resolve('./metro-transformer.js');
module.exports = config;
