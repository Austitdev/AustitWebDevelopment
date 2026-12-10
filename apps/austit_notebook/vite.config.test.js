/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { replaceInefficientStyleRegex } from './vite.config.js'

test('replaceInefficientStyleRegex removes the vulnerable style parser regex', () => {
	const unsafe = String.raw`let n = /\s*([\w\-\xa1-\uffff]+)\s*:(?:"(?:\\.|[^"])*"|'(?:\\.|[^'])*'|\(.*?\)|[^;])*/g, r;`
	const fixed = replaceInefficientStyleRegex(unsafe)

	assert.equal(fixed, String.raw`let n = /(?:^|;)\s*([\w\-\xa1-\uffff]+)\s*:/g, r;`)
	assert.doesNotMatch(fixed, /\(\?:"/)
})
