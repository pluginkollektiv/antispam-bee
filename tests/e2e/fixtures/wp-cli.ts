import { execSync } from 'child_process';

export class WpCli {
	optionGet( name: string ): any {
		return JSON.parse( this.run( `option get ${ name } --format=json` ) );
	}

	optionUpdate( name: string, value: unknown ): void {
		const json = JSON.stringify( value ).replace( /'/g, "'\\''" );
		this.run( `option update ${ name } '${ json }' --format=json` );
	}

	commentCreate( fields: Record<string, string | number> ): number {
		const args = Object.entries( fields )
			.map( ( [ k, v ] ) => `--${ k }="${ v }"` )
			.join( ' ' );
		const id = this.run( `comment create ${ args } --porcelain` );
		return parseInt( id, 10 );
	}

	commentDeleteAll(): void {
		const deleteByStatus = ( status: string ) => {
			const ids = this.run(
				`comment list --status=${ status } --format=ids`
			);
			if ( ids ) {
				ids.split( ' ' )
					.filter( Boolean )
					.forEach( ( id ) =>
						this.run( `comment delete ${ id } --force` )
					);
			}
		};
		deleteByStatus( 'spam' );
		deleteByStatus( 'hold' );
	}

	/**
	 * Whether the running core has `WP_HTML_Tag_Processor` (available since WP 6.2).
	 *
	 * The honeypot's whole-page output-buffer injection requires it; on older core,
	 * the rule stays unavailable regardless of the stored option.
	 */
	hasTagProcessor(): boolean {
		return (
			this.run(
				`eval 'echo class_exists( "WP_HTML_Tag_Processor" ) ? "1" : "0";'`
			) === '1'
		);
	}

	pluginActivate( slug: string ): void {
		this.run( `plugin activate ${ slug }` );
	}

	pluginDeactivate( slug: string ): void {
		this.run( `plugin deactivate ${ slug }` );
	}

	private run( args: string ): string {
		const cmd = `npx wp-env run cli --config=.wp-env.test.json wp ${ args }`;
		try {
			return execSync( cmd, {
				encoding: 'utf8',
				stdio: [ 'pipe', 'pipe', 'pipe' ],
				timeout: 30_000,
			} ).trim();
		} catch ( error: any ) {
			throw new Error( `WP-CLI failed: ${ cmd }\n${ error.stderr }` );
		}
	}
}
