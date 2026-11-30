/**
 * Namakom Chatbot — front-end chat window.
 * A shadow DOM isolates the widget from the theme's and Elementor's styles.
 */
( function () {
	'use strict';

	var config = window.nkcbChat;
	if ( ! config || ! document.body || ! Element.prototype.attachShadow ) {
		return;
	}

	var MAX_MESSAGES = 60;

	// The conversation lives only for the current page. A reload starts fresh,
	// so the welcome message appears again and no old answers linger.
	var state = { open: false, messages: [] };

	var host = document.createElement( 'div' );
	host.id = 'nkcb-chatbot';
	host.style.setProperty( '--nkcb-color', config.color );
	host.style.setProperty( '--nkcb-text', config.text );
	document.body.appendChild( host );

	var root = host.attachShadow( { mode: 'open' } );

	function el( tag, cls ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		return node;
	}

	var link = el( 'link' );
	link.rel = 'stylesheet';
	link.href = config.css;

	var widget = el( 'div', 'nkcb' );
	widget.hidden = true;
	root.appendChild( link );
	root.appendChild( widget );

	// Panel.
	var panel = el( 'div', 'nkcb-panel' );
	panel.hidden = true;

	var header = el( 'div', 'nkcb-head' );
	var title = el( 'span', 'nkcb-title' );
	title.textContent = config.title;
	var closeBtn = el( 'button', 'nkcb-close' );
	closeBtn.type = 'button';
	closeBtn.setAttribute( 'aria-label', config.closeLabel );
	closeBtn.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>';
	header.appendChild( title );
	header.appendChild( closeBtn );

	var log = el( 'div', 'nkcb-log' );

	var form = el( 'form', 'nkcb-form' );
	var input = el( 'input', 'nkcb-input' );
	input.type = 'text';
	input.autocomplete = 'off';
	input.maxLength = 500;
	input.placeholder = config.placeholder;
	input.setAttribute( 'aria-label', config.placeholder );
	var sendBtn = el( 'button', 'nkcb-send' );
	sendBtn.type = 'submit';
	sendBtn.setAttribute( 'aria-label', config.sendLabel );
	sendBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 20v-6l8-2-8-2V4l19 8z"/></svg>';
	form.appendChild( input );
	form.appendChild( sendBtn );

	panel.appendChild( header );
	panel.appendChild( log );
	panel.appendChild( form );
	widget.appendChild( panel );

	// Launcher.
	var launcher = el( 'button', 'nkcb-launcher' );
	launcher.type = 'button';
	launcher.setAttribute( 'aria-label', config.openLabel );
	launcher.setAttribute( 'aria-expanded', 'false' );
	var icon = el( 'span', 'nkcb-launcher-icon' );
	icon.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4a2 2 0 0 0-2 2v18l4-4h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2z"/></svg>';
	var iconClose = el( 'span', 'nkcb-launcher-close' );
	iconClose.hidden = true;
	iconClose.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>';
	launcher.appendChild( icon );
	launcher.appendChild( iconClose );
	widget.appendChild( launcher );

	widget.hidden = false;

	var typing = null;
	var busy = false;

	function scrollDown() {
		log.scrollTop = log.scrollHeight;
	}

	function externalizeLinks( box ) {
		box.querySelectorAll( 'a' ).forEach( function ( a ) {
			if ( a.hostname && a.hostname !== location.hostname ) {
				a.target = '_blank';
				a.rel = 'noopener noreferrer';
			}
		} );
	}

	function suggestionChips( suggestions, message ) {
		var wrap = el( 'div', 'nkcb-suggest' );
		var label = el( 'div', 'nkcb-suggest-label' );
		label.textContent = config.suggestLabel;
		wrap.appendChild( label );

		suggestions.forEach( function ( s ) {
			if ( ! s || ! s.text ) {
				return;
			}
			var chip = el( 'button', 'nkcb-chip' );
			chip.type = 'button';
			chip.textContent = s.text;
			chip.addEventListener( 'click', function () {
				// Remove the chips, show the chosen question as sent, then answer it.
				wrap.remove();
				if ( message ) {
					message.suggestions = null;
				}
				addBubble( userBubble( s.text ) );
				state.messages.push( { role: 'user', text: s.text } );
				ask( s.text );
			} );
			wrap.appendChild( chip );
		} );

		return wrap;
	}

	function botBubble( html, suggestions, message ) {
		var bubble = el( 'div', 'nkcb-msg nkcb-bot' );
		var box = el( 'div', 'nkcb-bubble' );
		box.innerHTML = html;
		externalizeLinks( box );
		bubble.appendChild( box );

		if ( suggestions && suggestions.length ) {
			bubble.appendChild( suggestionChips( suggestions, message ) );
		}

		return bubble;
	}

	function userBubble( text ) {
		var bubble = el( 'div', 'nkcb-msg nkcb-user' );
		var box = el( 'div', 'nkcb-bubble' );
		box.textContent = text;
		bubble.appendChild( box );
		return bubble;
	}

	function addBubble( node ) {
		log.appendChild( node );
		while ( log.childNodes.length > MAX_MESSAGES ) {
			log.removeChild( log.firstChild );
		}
		scrollDown();
	}

	function setOpen( open, focus ) {
		state.open = open;
		panel.hidden = ! open;
		launcher.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		icon.hidden = open;
		iconClose.hidden = ! open;
		launcher.classList.toggle( 'is-open', open );

		if ( open ) {
			if ( ! state.messages.length ) {
				var welcome = botBubble( config.welcome );
				addBubble( welcome );
				state.messages.push( { role: 'bot', html: welcome.querySelector( '.nkcb-bubble' ).innerHTML } );
			}
			if ( focus ) {
				input.focus();
			}
		} else if ( focus ) {
			launcher.focus();
		}
	}

	function showTyping() {
		if ( typing ) {
			return;
		}
		typing = el( 'div', 'nkcb-msg nkcb-bot nkcb-typing' );
		typing.innerHTML = '<div class="nkcb-bubble"><span></span><span></span><span></span></div>';
		addBubble( typing );
	}

	function hideTyping() {
		if ( typing ) {
			typing.remove();
			typing = null;
		}
	}

	async function ask( text ) {
		if ( busy ) {
			return;
		}
		busy = true;
		showTyping();

		var response = null;

		try {
			var result = await fetch( config.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { question: text } )
			} );
			response = await result.json();
		} catch ( e ) {
			response = null;
		}

		hideTyping();
		busy = false;

		if ( response && response.answer ) {
			var message = { role: 'bot', html: '', suggestions: null };
			var node = botBubble( response.answer, response.suggestions, message );
			addBubble( node );
			message.html = node.querySelector( '.nkcb-bubble' ).innerHTML;
			message.suggestions = ( response.suggestions && response.suggestions.length ) ? response.suggestions : null;
			state.messages.push( message );
		} else {
			var fallback = botBubble( '<p>' + config.error + '</p>' );
			addBubble( fallback );
			state.messages.push( { role: 'bot', html: fallback.querySelector( '.nkcb-bubble' ).innerHTML, suggestions: null } );
		}
	}

	function submit() {
		var text = input.value.replace( /^\s+|\s+$/g, '' );
		if ( ! text || busy ) {
			return;
		}
		input.value = '';
		addBubble( userBubble( text ) );
		state.messages.push( { role: 'user', text: text } );
		ask( text );
	}

	launcher.addEventListener( 'click', function () {
		setOpen( ! state.open, true );
	} );

	closeBtn.addEventListener( 'click', function () {
		setOpen( false, true );
	} );

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		submit();
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Escape' && state.open ) {
			setOpen( false, true );
		}
	} );

	// Open the chat window right away when the page loads.
	setOpen( true, false );
} )();
