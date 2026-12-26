<?php
namespace AssociazioneSemplice;

defined( 'ABSPATH' ) || exit;

/**
 * Cache breve delle schede della Bacheca che costano di più (oggi: «Pagamenti da incassare», che con migliaia di soci e di iscrizioni calcola tutto a ogni apertura).
 * Si conserva solo il testo già disegnato di una scheda uguale per tutti (niente moduli, niente codici di sicurezza: chi la usa lo garantisce) e solo per chi ha già il permesso di vederla.
 *
 * Non si serve mai un dato vecchio dopo un cambio: ogni scrittura su una tabella del plugin (tranne registri e sessioni, che non cambiano ciò che la scheda mostra) e ogni
 * cambio delle impostazioni cambia una «generazione» che fa parte della chiave. In più la chiave porta la data di oggi, la lingua e la versione, e ogni voce scade da sola dopo
 * {@see self::TTL} secondi.
 */
final class DashboardCache {

	const GEN_OPTION = 'asem_dash_gen';

	const TTL = 600;

	/** Tabelle che si scrivono di continuo ma non cambiano ciò che mostrano le schede (registri, sessioni, code, contatori). */
	const IGNORED = 'audit_log|member_sessions|member_challenges|member_auth|broadcast_rcpt|sms_queue|push_subs|newsletter_sync|counters|import_batches|reminders|mail_log';

	/** @var bool la generazione è già cambiata in questa richiesta */
	private static $bumped = false;

	public static function register(): void {
		add_filter( 'query', array( __CLASS__, 'on_query' ) );
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'bump' ) );
		add_action( 'add_option_' . Settings::OPTION, array( __CLASS__, 'bump' ) );
	}

	/** @param mixed $query */
	public static function on_query( $query ) {
		if ( ! self::$bumped && is_string( $query ) && 1 === preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query ) ) {
			$p = Db::db()->prefix . 'asem_';
			if ( false !== strpos( $query, $p ) && 1 !== preg_match( '/\b' . preg_quote( $p, '/' ) . '(' . self::IGNORED . ')\b/', $query ) ) {
				self::bump();
			}
		}
		return $query;
	}

	/** I dati sono cambiati: le schede conservate non valgono più. */
	public static function bump(): void {
		self::$bumped = true;
		update_option( self::GEN_OPTION, (string) hrtime( true ), true );
	}

	/** Chiave della scheda: cambia con i dati, il giorno, la lingua e la versione. */
	public static function key( string $name ): string {
		return 'asem_dc_' . md5( $name . '|' . (string) get_option( self::GEN_OPTION, '0' ) . '|' . current_time( 'Y-m-d' ) . '|' . determine_locale() . '|' . ( defined( 'ASEM_VERSION' ) ? ASEM_VERSION : '' ) . '|' . ( defined( 'ASEM_PRO_VERSION' ) ? ASEM_PRO_VERSION : '' ) );
	}

	/** Scrive la scheda: quella conservata se c'è ancora, altrimenti la disegna con $render (che scrive in uscita) e la conserva. */
	public static function remember( string $name, callable $render ): void {
		$key  = self::key( $name );
		$html = get_transient( $key );
		if ( is_string( $html ) ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- testo già disegnato e protetto da chi ha scritto la scheda
			return;
		}
		ob_start();
		$render();
		$html = (string) ob_get_clean();
		set_transient( $key, $html, self::TTL );
		self::$bumped = false; // da qui una nuova scrittura, anche nella stessa richiesta, deve cambiare di nuovo la generazione
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- idem
	}
}
