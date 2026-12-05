const path = require('path');
const { getDefaultConfig } = require('expo/metro-config');
const { withNativeWind } = require('nativewind/metro');
const { withAssistantProxy } = require('./scripts/assistant-proxy');

const config = getDefaultConfig(__dirname);

// backend/ es el proyecto Laravel de la API (no forma parte del bundle de la app): Metro no lo recorre
const escapeRegExp = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const backendDir = new RegExp(`^(${escapeRegExp(path.join(__dirname, 'backend'))}|backend)[\\\\/].*$`);
config.resolver.blockList = [...[].concat(config.resolver.blockList ?? []), backendDir];

// En web el asistente pasa por este proxy: la API de GoDubi no admite CORS (scripts/assistant-proxy.js)
const enhance = config.server.enhanceMiddleware;
config.server.enhanceMiddleware = (middleware, server) =>
  withAssistantProxy(enhance ? enhance(middleware, server) : middleware);

module.exports = withNativeWind(config, { input: './src/global.css' });
