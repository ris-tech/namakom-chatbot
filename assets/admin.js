/**
 * Namakom Chatbot — settings page "Frage testen".
 */
( function () {
	'use strict';

	var config = window.nkcbAdmin;
	if ( ! config ) {
		return;
	}

	var input = document.getElementById( 'nkcb-test-question' );
	var run = document.getElementById( 'nkcb-test-run' );
	var result = document.getElementById( 'nkcb-test-result' );
	var thresholdField = document.getElementById( 'nkcb-threshold' );

	function show( html ) {
		result.innerHTML = html;
	}

	async function test() {
		var question = input.value.replace( /^\s+|\s+$/g, '' );

		if ( ! question ) {
			show( '<p class="description">' + config.empty + '</p>' );
			return;
		}

		var threshold = parseInt( thresholdField.value, 10 );
		if ( ! ( threshold >= 1 && threshold <= 100 ) ) {
			threshold = config.threshold;
		}

		run.disabled = true;
		run.textContent = '…';

		var data = null;

		try {
			var res = await fetch( config.endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': config.nonce
				},
				body: JSON.stringify( { question: question } )
			} );
			data = await res.json();
		} catch ( e ) {
			data = null;
		}

		run.disabled = false;
		run.textContent = 'Testen';

		if ( ! data || ! Array.isArray( data ) ) {
			show( '<p class="description">' + config.error + '</p>' );
			return;
		}

		if ( ! data.length ) {
			show( '<p class="description">' + config.noMatch + '</p>' );
			return;
		}

		var html = '';
		html += '<table class="widefat striped" style="max-width:760px;"><thead><tr><th style="width:90px;">' + config.title + '</th><th>' + config.question + '</th></tr></thead><tbody>';

		data.forEach( function ( row, index ) {
			var passes = row.score >= threshold;
			html += '<tr>';
			html += '<td>' + row.score + '&nbsp;%</td>';
			html += '<td>' + escapeHtml( row.title );
			if ( row.phrase && row.phrase !== row.title ) {
				html += ' <span class="description" style="margin-left:6px;">(' + escapeHtml( row.phrase ) + ')</span>';
			}
			if ( index === 0 ) {
				html += '<br><span class="description">' + ( passes ? config.match : config.noMatch ) + '</span>';
			}
			html += '</td></tr>';
		} );

		html += '</tbody></table>';
		show( html );
	}

	function escapeHtml( text ) {
		var div = document.createElement( 'div' );
		div.textContent = text;
		return div.innerHTML;
	}

	run.addEventListener( 'click', test );
	input.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Enter' ) {
			event.preventDefault();
			test();
		}
	} );
} )();
