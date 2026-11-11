'use strict';

const assert = require('node:assert/strict');
const test = require('node:test');
const { classifyFailedRequest, routePath, safeFailureCode } = require('./request-failure-diagnostics.cjs');

test('only a main-frame asset abort coinciding with a document navigation is classified as cancellation', () => {
  assert.equal(classifyFailedRequest({
    errorText: 'net::ERR_ABORTED', resourceType: 'script', isMainFrame: true, navigationChanged: true,
  }), 'NAVIGATION_CANCELLATION');

  for (const input of [
    { errorText: 'net::ERR_ABORTED', resourceType: 'script', isMainFrame: true, navigationChanged: false },
    { errorText: 'net::ERR_ABORTED', resourceType: 'script', isMainFrame: false, navigationChanged: true },
    { errorText: 'net::ERR_CONNECTION_RESET', resourceType: 'script', isMainFrame: true, navigationChanged: true },
    { errorText: 'net::ERR_ABORTED', resourceType: 'document', isMainFrame: true, navigationChanged: true },
  ]) assert.equal(classifyFailedRequest(input), 'UNEXPECTED_FAILURE');
});

test('request diagnostics retain the path and error category without query values', () => {
  assert.equal(routePath('http://127.0.0.1:4174/quiz?question=private&token=secret'), '/quiz');
  assert.equal(routePath('not a URL'), '/[unavailable]');
  assert.equal(safeFailureCode('net::ERR_ABORTED'), 'net::ERR_ABORTED');
  assert.equal(safeFailureCode('private exception text'), 'REQUEST_FAILED');
});
