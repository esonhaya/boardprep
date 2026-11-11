'use strict';

function safePathname(rawUrl) {
  try {
    const pathname = new URL(rawUrl).pathname;
    return pathname.slice(0, 240) || '/';
  } catch {
    return '/[unavailable]';
  }
}

function safeFailureCode(errorText) {
  const match = /^net::(ERR_[A-Z0-9_]+)$/.exec(String(errorText || ''));
  return match ? `net::${match[1]}` : 'REQUEST_FAILED';
}

function classifyFailedRequest({ errorText, resourceType, isMainFrame, navigationChanged }) {
  if (resourceType !== 'document'
      && isMainFrame === true
      && navigationChanged === true
      && errorText === 'net::ERR_ABORTED') {
    return 'NAVIGATION_CANCELLATION';
  }
  return 'UNEXPECTED_FAILURE';
}

module.exports = { classifyFailedRequest, routePath: safePathname, safeFailureCode };
