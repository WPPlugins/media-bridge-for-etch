( function ( $, wp ) {
	'use strict';

	const config = window.uplinkMbeMediaModal;
	if ( ! config || ! wp?.media?.view?.MediaFrame?.Select ) {
		return;
	}

	async function request( data ) {
		const body = new FormData();
		body.append( 'action', 'uplink_mbe_native_state' );
		body.append( 'nonce', config.nonce );
		Object.entries( data ).forEach( ( [ key, value ] ) => body.append( key, value ) );

		const response = await fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body,
		} );
		const payload = await response.json();
		if ( ! response.ok || ! payload.success ) {
			throw new Error( payload.data?.message || config.strings.error );
		}
		return payload.data || {};
	}

	const CollectionsView = wp.media.View.extend( {
		className: 'uplink-mbe-modal-browser',

		events: {
			'click .uplink-mbe-modal-collection': 'selectCollection',
			'click .uplink-mbe-modal-item': 'toggleAttachment',
			'submit .uplink-mbe-modal-search': 'searchMedia',
		},

		initialize( options ) {
			this.controller = options.controller;
			this.selection = this.controller.state().get( 'selection' );
			this.filter = 'all';
			this.collection = 0;
			this.search = '';
			this.page = 1;
			this.pages = 1;
			this.media = [];
			this.collections = [];
			this.loading = false;
			this.requestId = 0;

			const library = this.controller.state().get( 'library' );
			const type = library?.props?.get( 'type' );
			this.mediaType = 'string' === typeof type ? type : '';
			if ( this.selection ) {
				this.listenTo( this.selection, 'add remove reset', this.updateSelected );
			}
		},

		render() {
			this.$el.empty().attr( {
				role: 'region',
				'aria-labelledby': 'uplink-mbe-modal-heading',
			} ).addClass( `uplink-mbe-theme-${ config.appearance || 'auto' }` );

			const header = $( '<header class="uplink-mbe-modal-header" />' );
			header.append( $( '<div />' ).append(
				$( '<h2 id="uplink-mbe-modal-heading" />' ).text( config.strings.heading ),
				$( '<p />' ).text( config.strings.instructions )
			) );
			const form = $( '<form class="uplink-mbe-modal-search" role="search" />' );
			form.append(
				$( '<label class="screen-reader-text" for="uplink-mbe-modal-search-input" />' ).text( config.strings.searchLabel ),
				$( '<input id="uplink-mbe-modal-search-input" type="search" />' ).attr( 'placeholder', `${ config.strings.search }…` ),
				$( '<button type="submit" class="button" />' ).text( config.strings.search )
			);
			header.append( form );

			this.$collections = $( '<nav class="uplink-mbe-modal-collections" />' ).attr( 'aria-label', config.strings.tab );
			this.$grid = $( '<div class="uplink-mbe-modal-grid" aria-live="polite" />' );
			this.$loading = $( '<p class="uplink-mbe-modal-scroll-status" aria-live="polite" />' );
			this.$results = $( '<main class="uplink-mbe-modal-results" />' ).append( this.$grid, this.$loading );
			this.$results.on( 'scroll.uplinkMbe', () => this.maybeLoadMore() );
			const content = $( '<div class="uplink-mbe-modal-content" />' ).append(
				$( '<aside class="uplink-mbe-modal-sidebar" />' ).append( this.$collections ),
				this.$results
			);

			this.$el.append( header, content );
			this.fetchMedia( false );
			return this;
		},

		async fetchMedia( append ) {
			if ( this.loading && append ) {
				return;
			}
			this.loading = true;
			const requestId = ++this.requestId;
			if ( ! append ) {
				this.$grid.empty().append( $( '<p class="uplink-mbe-modal-message" />' ).text( config.strings.loading ) );
			}
			this.$loading.text( append ? config.strings.loading : '' );

			try {
				const data = await request( {
					filter: this.filter,
					collection: this.collection,
					page: this.page,
					search: this.search,
					type: this.mediaType,
				} );
				if ( requestId !== this.requestId ) {
					return;
				}
				this.collections = data.collections || [];
				this.pages = data.pagination?.pages || 1;
				this.media = append ? this.media.concat( data.media || [] ) : ( data.media || [] );
				this.renderCollections();
				this.renderMedia();
			} catch ( error ) {
				this.$grid.empty().append( $( '<p class="uplink-mbe-modal-message is-error" />' ).text( error.message ) );
			} finally {
				if ( requestId !== this.requestId ) {
					return;
				}
				this.loading = false;
				this.$loading.text( '' );
				window.requestAnimationFrame( () => this.maybeLoadMore() );
			}
		},

		renderCollections() {
			this.$collections.empty();
			this.$collections.append(
				this.collectionButton( config.strings.allMedia, 'all', 0, false ),
				this.collectionButton( config.strings.uncategorized, 'uncategorized', 0, false )
			);
			this.collections.filter( ( item ) => 0 === item.parent ).forEach( ( item ) => {
				this.$collections.append( this.collectionButton( item.name, 'collection', item.id, false ) );
				this.collections.filter( ( child ) => child.parent === item.id ).forEach( ( child ) => {
					this.$collections.append( this.collectionButton( child.name, 'collection', child.id, true ) );
				} );
			} );
		},

		collectionButton( label, filter, collection, child ) {
			const active = this.filter === filter && this.collection === collection;
			return $( '<button type="button" class="uplink-mbe-modal-collection" />' )
				.toggleClass( 'is-child', child )
				.toggleClass( 'is-active', active )
				.attr( {
					'data-filter': filter,
					'data-collection': collection,
					'aria-pressed': active ? 'true' : 'false',
				} )
				.append( $( '<span class="dashicons dashicons-open-folder" aria-hidden="true" />' ), $( '<span />' ).text( label ) );
		},

		renderMedia() {
			this.$grid.empty();
			if ( ! this.media.length ) {
				this.$grid.append( $( '<p class="uplink-mbe-modal-message" />' ).text( config.strings.empty ) );
				return;
			}

			this.media.forEach( ( media ) => {
				const selected = Boolean( this.selection?.get( media.id ) );
				const label = config.strings.selectMedia.replace( '%s', media.title );
				const button = $( '<button type="button" class="uplink-mbe-modal-item" />' )
					.toggleClass( 'is-selected', selected )
					.attr( {
						'data-id': media.id,
						'aria-label': label,
						'aria-pressed': selected ? 'true' : 'false',
					} );
				const thumbnail = $( '<img />' )
					.attr( { src: media.thumbnail, alt: media.alt || '' } )
					.css( {
						'object-fit': media.isImage ? 'cover' : 'contain',
					} );
				const thumb = $( '<span class="uplink-mbe-modal-thumb" />' ).append( thumbnail );
				const details = $( '<span class="uplink-mbe-modal-details" />' ).append(
					$( '<span class="uplink-mbe-modal-item-title" />' ).text( media.title ),
					$( '<span class="uplink-mbe-modal-filename" />' ).text( media.filename )
				);
				const badges = $( '<span class="uplink-mbe-modal-badges" />' );
				media.collections.forEach( ( id ) => {
					const collection = this.collections.find( ( item ) => item.id === id );
					if ( collection ) {
						badges.append( $( '<span class="uplink-mbe-modal-badge" />' ).text( collection.name ) );
					}
				} );
				details.append( badges );
				const footer = $( '<span class="uplink-mbe-modal-footer" />' );
				if ( media.alt ) {
					footer.append(
						$( '<span class="uplink-mbe-modal-alt-status" role="img" />' )
							.attr( { 'aria-label': config.strings.altTextPresent, title: config.strings.altTextPresent } )
							.append( $( '<img alt="" aria-hidden="true" />' ).attr( 'src', config.altIconUrl ) )
					);
				}
				button.append(
					thumb,
					details,
					footer,
					$( '<span class="uplink-mbe-modal-item-check dashicons dashicons-yes-alt" aria-hidden="true" />' )
				);
				this.$grid.append( button );
			} );
		},

		selectCollection( event ) {
			this.filter = event.currentTarget.dataset.filter;
			this.collection = Number( event.currentTarget.dataset.collection ) || 0;
			this.page = 1;
			this.media = [];
			this.fetchMedia( false );
		},

		searchMedia( event ) {
			event.preventDefault();
			this.search = this.$( '#uplink-mbe-modal-search-input' ).val().trim();
			this.page = 1;
			this.media = [];
			this.fetchMedia( false );
		},

		maybeLoadMore() {
			const results = this.$results?.[ 0 ];
			if ( ! results || this.loading || this.page >= this.pages ) {
				return;
			}
			if ( results.scrollTop + results.clientHeight >= results.scrollHeight - 240 ) {
				this.page += 1;
				this.fetchMedia( true );
			}
		},

		toggleAttachment( event ) {
			const id = Number( event.currentTarget.dataset.id );
			const attachment = wp.media.attachment( id );
			const update = () => {
				if ( this.selection.get( id ) ) {
					this.selection.remove( this.selection.get( id ) );
				} else {
					this.selection.add( attachment );
				}
				this.updateSelected();
			};
			if ( attachment.get( 'url' ) ) {
				update();
			} else {
				attachment.fetch().done( update );
			}
		},

		updateSelected() {
			if ( ! this.$grid ) {
				return;
			}
			this.$grid.find( '.uplink-mbe-modal-item' ).each( ( index, element ) => {
				const selected = Boolean( this.selection?.get( Number( element.dataset.id ) ) );
				$( element ).toggleClass( 'is-selected', selected ).attr( 'aria-pressed', selected ? 'true' : 'false' );
			} );
		},
	} );

	const selectPrototype = wp.media.view.MediaFrame.Select.prototype;
	if ( ! selectPrototype.uplinkMbeCollectionsPatched ) {
		const originalBindHandlers = selectPrototype.bindHandlers;
		const originalBrowseRouter = selectPrototype.browseRouter;
		const originalBrowseContent = selectPrototype.browseContent;

		selectPrototype.bindHandlers = function () {
			originalBindHandlers.apply( this, arguments );
			this.on( 'content:render:uplink-mbe-collections', function () {
				this.$el.removeClass( 'hide-toolbar' );
				this.content.set( new CollectionsView( { controller: this } ) );
			}, this );
		};

		selectPrototype.browseRouter = function ( routerView ) {
			originalBrowseRouter.apply( this, arguments );
			routerView.set( {
				'uplink-mbe-collections': {
					text: config.strings.tab,
					priority: 60,
				},
			} );

			if ( config.defaultMediaScreen ) {
				routerView.unset( 'browse' );
				if ( 'upload' !== this.content.mode() && 'uplink-mbe-collections' !== this.content.mode() ) {
					this.content.mode( 'uplink-mbe-collections' );
				}
			}
		};

		selectPrototype.browseContent = function ( contentRegion ) {
			if ( config.defaultMediaScreen ) {
				this.$el.removeClass( 'hide-toolbar' );
				contentRegion.view = new CollectionsView( { controller: this } );
				return;
			}

			originalBrowseContent.apply( this, arguments );
		};

		selectPrototype.uplinkMbeCollectionsPatched = true;
	}
}( window.jQuery, window.wp ) );
