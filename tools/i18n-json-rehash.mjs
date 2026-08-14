// Repair the JSON translation files that `wp i18n make-json` writes.
//
// make-json derives each JS file's translation-JSON name and its `source` field
// by stripping a ".min.js" suffix from the path — but the dots in its regex are
// unescaped: `preg_replace( "/.min.{ext}$/", ".{ext}", $path )`. So any path whose
// tail matches [any]min[any]js is corrupted, not just minified ones:
//
//     assets/admin.js  ->  assets/a.js        ("dmin.js" is stripped)
//
// The JSON is then named after md5("assets/a.js"), and WordPress — which loads
// md5("assets/admin.js") — never finds it, so those strings stay untranslated.
//
// This reverses the damage: it replays make-json's exact transform over the real
// .js files to learn which corrupted source came from which real file, then puts
// the real path back into `source` and renames the JSON to the hash WordPress
// expects. The regex below is intentionally the same broken one make-json uses —
// it must mirror make-json's behaviour, so do NOT "fix" its escaping.

import { readdirSync, readFileSync, writeFileSync, unlinkSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { join } from 'node:path';

const LANG_DIR = 'languages';
const SKIP_DIRS = new Set( [ 'node_modules', 'vendor', 'tools', LANG_DIR ] );

/** make-json's exact filename transform — unescaped dots on purpose (see above). */
const mangle = ( path ) => path.replace( /.min.js$/, '.js' );

const md5 = ( value ) => createHash( 'md5' ).update( value ).digest( 'hex' );

/** Every shippable .js file, path relative to the plugin root. */
function jsFiles( dir = '.', out = [] ) {
	for ( const entry of readdirSync( dir, { withFileTypes: true } ) ) {
		if ( entry.isDirectory() ) {
			if ( ! SKIP_DIRS.has( entry.name ) ) {
				jsFiles( join( dir, entry.name ), out );
			}
		} else if ( entry.name.endsWith( '.js' ) ) {
			out.push( join( dir, entry.name ).replace( /^\.\//, '' ) );
		}
	}
	return out;
}

// corrupted source -> real source
const realByMangled = new Map( jsFiles().map( ( file ) => [ mangle( file ), file ] ) );

for ( const name of readdirSync( LANG_DIR ) ) {
	if ( ! name.endsWith( '.json' ) ) {
		continue;
	}

	const path = join( LANG_DIR, name );
	const json = JSON.parse( readFileSync( path, 'utf8' ) );
	const real = realByMangled.get( json.source );

	// Already the real source, or a JSON we don't own: leave it.
	if ( ! real || real === json.source ) {
		continue;
	}

	json.source = real;

	const fixed = name.replace( /-[0-9a-f]{32}\.json$/, `-${ md5( real ) }.json` );
	writeFileSync( join( LANG_DIR, fixed ), JSON.stringify( json ) );

	if ( fixed !== name ) {
		unlinkSync( path );
	}

	console.log( `${ name } -> ${ fixed } (${ real })` );
}
