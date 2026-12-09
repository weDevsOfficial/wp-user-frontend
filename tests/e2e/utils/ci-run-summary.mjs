#!/usr/bin/env node
/**
 * The CI run summary of a grouped e2e run (e2e-wpuf.yml, Pro's e2e-wpuf-pro.yml).
 *
 * Reads every group's blob reports from <dir>/blob-report-<group>/, merges each
 * group to JSON with Playwright's own merge-reports, and writes one Markdown
 * summary to $GITHUB_STEP_SUMMARY (stdout outside CI): the overall result, a
 * table per group (passed / failed / flaky / skipped / time), every failed test
 * with its file:line and the first line of its error, and the flaky tests.
 *
 * Usage: node utils/ci-run-summary.mjs <dir> [report-url]
 */
import { execFileSync } from 'node:child_process';
import { appendFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const dir = process.argv[ 2 ] || 'blob-reports';
const reportUrl = process.argv[ 3 ] || '';
const prefix = 'blob-report-';

// Markdown table cells: no pipes or new lines, ANSI colours stripped.
const cell = ( text ) => String( text ?? '' ).replace( /\x1b\[[0-9;]*m/g, '' ).replace( /\|/g, '\\|' ).replace( /\s+/g, ' ' ).trim();
const minutes = ( ms ) => ( ms >= 60000 ? `${ Math.floor( ms / 60000 ) }m ${ Math.round( ( ms % 60000 ) / 1000 ) }s` : `${ Math.round( ms / 1000 ) }s` );

const groups = readdirSync( dir, { withFileTypes: true } )
    .filter( ( entry ) => entry.isDirectory() && entry.name.startsWith( prefix ) )
    .map( ( entry ) => entry.name.slice( prefix.length ) )
    .sort();

const rows = [];
const failed = [];
const flaky = [];

for ( const group of groups ) {
    const row = { group, passed: 0, failed: 0, flaky: 0, skipped: 0, duration: 0, error: '' };
    rows.push( row );

    let report;
    try {
        const json = execFileSync( 'npx', [ 'playwright', 'merge-reports', '--reporter', 'json', join( dir, prefix + group ) ], { encoding: 'utf8', maxBuffer: 256 * 1024 * 1024, stdio: [ 'ignore', 'pipe', 'ignore' ] } );
        report = JSON.parse( json );
    } catch ( e ) {
        row.error = 'no report (the group did not finish)';
        continue;
    }

    row.duration = report.stats?.duration || 0;

    const walk = ( suite ) => {
        for ( const spec of suite.specs || [] ) {
            for ( const test of spec.tests || [] ) {
                const where = `${ spec.file }:${ spec.line }`;
                if ( 'expected' === test.status ) {
                    row.passed++;
                } else if ( 'skipped' === test.status ) {
                    row.skipped++;
                } else if ( 'flaky' === test.status ) {
                    row.flaky++;
                    flaky.push( { group, title: spec.title, where } );
                } else {
                    row.failed++;
                    const last = ( test.results || [] ).at( -1 ) || {};
                    const message = ( last.error?.message || last.errors?.[ 0 ]?.message || last.status || '' ).split( '\n' ).find( ( line ) => line.trim() ) || '';
                    failed.push( { group, title: spec.title, where, project: test.projectName, message } );
                }
            }
        }
        ( suite.suites || [] ).forEach( walk );
    };
    ( report.suites || [] ).forEach( walk );
}

const total = rows.reduce( ( sum, row ) => ( { passed: sum.passed + row.passed, failed: sum.failed + row.failed, flaky: sum.flaky + row.flaky, skipped: sum.skipped + row.skipped } ), { passed: 0, failed: 0, flaky: 0, skipped: 0 } );
const broken = rows.filter( ( row ) => row.error );
const green = ! total.failed && ! broken.length;

let md = `## ${ green ? '✅' : '❌' } E2E: ${ total.passed } passed, ${ total.failed } failed, ${ total.flaky } flaky, ${ total.skipped } skipped (${ groups.length } groups)\n\n`;

if ( reportUrl ) {
    md += `Full HTML report (traces, screenshots): the \`playwright-report\` artifact of [this run](${ reportUrl }).\n\n`;
}

md += '| Group | Result | ✅ Passed | ❌ Failed | ⚠️ Flaky | ⏭️ Skipped | Time |\n|---|---|---:|---:|---:|---:|---:|\n';
for ( const row of rows.sort( ( a, b ) => ( b.failed - a.failed ) || ( b.duration - a.duration ) ) ) {
    const result = row.error ? `❌ ${ row.error }` : ( row.failed ? '❌' : ( row.flaky ? '⚠️' : '✅' ) );
    md += `| ${ cell( row.group ) } | ${ result } | ${ row.passed } | ${ row.failed } | ${ row.flaky } | ${ row.skipped } | ${ minutes( row.duration ) } |\n`;
}

if ( failed.length ) {
    md += `\n### ❌ Failed tests (${ failed.length })\n\n| Group | Test | Where | Error |\n|---|---|---|---|\n`;
    for ( const test of failed ) {
        md += `| ${ cell( test.group ) } | ${ cell( test.title ) } | \`${ cell( test.where ) }\` | ${ cell( test.message ).slice( 0, 220 ) } |\n`;
    }
}

if ( flaky.length ) {
    md += `\n<details><summary>⚠️ Flaky tests (${ flaky.length }): passed on retry</summary>\n\n`;
    md += flaky.map( ( test ) => `- **${ cell( test.group ) }**: ${ cell( test.title ) } (\`${ cell( test.where ) }\`)` ).join( '\n' ) + '\n\n</details>\n';
}

if ( process.env.GITHUB_STEP_SUMMARY ) {
    appendFileSync( process.env.GITHUB_STEP_SUMMARY, md );
} else {
    process.stdout.write( md );
}
