#!/usr/bin/env node
'use strict';
// A script entry built as CommonJS and as an IIFE.
const parts = ['marker-cli-start', 'çà', 'marker-cli-end'];
globalThis.__honeypotLog = (globalThis.__honeypotLog ?? []).concat(parts.map((part) => part.toUpperCase()));
