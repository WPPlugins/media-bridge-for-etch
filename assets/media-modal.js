( function ( $, wp ) {
	'use strict';

	const config = window.uplinkMbeMediaModal;
	if ( ! config || ! wp?.media?.view?.MediaFrame?.Select ) {
		return;
	}

	async function request( action, data ) {
		const body = new FormData();
		body.append( 'action', action );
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

	async function refreshAfterUpload( frame, attachment ) {
		const id = Number( attachment.get( 'id' ) || attachment.id );
		if ( ! id ) {
			return;
		}

		const collection = Number( frame.uplinkMbeCollectionId ) || 0;
		const shouldAssign = 'collection' === frame.uplinkMbeCollectionFilter && collection;
		try {
			if ( shouldAssign ) {
				await request( 'uplink_mbe_assign_media', {
					media_ids: JSON.stringify( [ id ] ),
					collection,
					mode: 'add',
				} );
			}
		} catch ( error ) {
			frame.uplinkMbeUploadError = error.message;
		} finally {
			const currentView = frame.uplinkMbeCollectionsView;
			if ( currentView ) {
				currentView.resetAndFetch();
			}
		}
	}

	function watchUpload( frame, attachment ) {
		let handled = false;
		const complete = () => {
			if ( handled || attachment.get( 'uploading' ) || ! ( attachment.get( 'id' ) || attachment.id ) ) {
				return;
			}
			handled = true;
			attachment.off( 'change:uploading change:id', complete );
			refreshAfterUpload( frame, attachment );
		};

		attachment.on( 'change:uploading change:id', complete );
		complete();
	}

	const CollectionsView = wp.media.View.extend( {
		className: 'uplink-mbe-modal-browser',

		events: {
			'click .uplink-mbe-modal-collection-toggle': 'toggleCollection',
			'click .uplink-mbe-modal-collection': 'selectCollection',
			'click .uplink-mbe-modal-item': 'toggleAttachment',
			'submit .uplink-mbe-modal-search': 'searchMedia',
			'change .uplink-mbe-modal-type-filter': 'changeTypeFilter',
			'change .uplink-mbe-modal-extension-filter': 'changeExtensionFilter',
			'change .uplink-mbe-modal-date-filter': 'changeDateFilter',
			'click .uplink-mbe-modal-clear-filters': 'clearFilters',
		},

		initialize( options ) {
			this.controller = options.controller;
			this.selection = this.controller.state().get( 'selection' );
			this.filter = this.controller.uplinkMbeCollectionFilter || 'all';
			this.collection = Number( this.controller.uplinkMbeCollectionId ) || 0;
			this.controller.uplinkMbeCollectionsView = this;
			this.search = '';
			this.page = 1;
			this.pages = 1;
			this.media = [];
			this.collections = [];
			this.counts = { all: 0, uncategorized: 0 };
			this.months = [];
			this.extensions = [];
			this.extension = '';
			this.date = '';
			this.collapsedCollections = new Set();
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
			const tools = $( '<div class="uplink-mbe-modal-tools" />' );
			const filters = $( '<div class="uplink-mbe-modal-filters" />' );
			this.$typeFilter = $( '<select class="uplink-mbe-modal-type-filter" />' ).attr( 'aria-label', config.strings.filterByType );
			[
				[ '', config.strings.allTypes ],
				[ 'image', config.strings.images ],
				[ 'audio', config.strings.audio ],
				[ 'video', config.strings.video ],
				[ 'application', config.strings.documents ],
			].forEach( ( option ) => this.$typeFilter.append( $( '<option />' ).val( option[ 0 ] ).text( option[ 1 ] ) ) );
			this.$extensionFilter = $( '<select class="uplink-mbe-modal-extension-filter" />' ).attr( 'aria-label', config.strings.filterByExtension );
			this.$dateFilter = $( '<select class="uplink-mbe-modal-date-filter" />' ).attr( 'aria-label', config.strings.filterByDate );
			this.$clearFilters = $( '<button type="button" class="button uplink-mbe-modal-clear-filters" />' ).text( config.strings.clearFilters );
			filters.append( this.$typeFilter, this.$extensionFilter, this.$dateFilter, this.$clearFilters );

			const form = $( '<form class="uplink-mbe-modal-search" role="search" />' );
			form.append(
				$( '<label class="screen-reader-text" for="uplink-mbe-modal-search-input" />' ).text( config.strings.searchLabel ),
				$( '<input id="uplink-mbe-modal-search-input" type="search" />' ).attr( 'placeholder', `${ config.strings.search }…` ),
				$( '<button type="submit" class="button" />' ).text( config.strings.search )
			);
			tools.append( filters, form );
			header.append( tools );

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
				const data = await request( 'uplink_mbe_native_state', {
					filter: this.filter,
					collection: this.collection,
					page: this.page,
					search: this.search,
					type: this.mediaType,
					extension: this.extension,
					date: this.date,
				} );
				if ( requestId !== this.requestId ) {
					return;
				}
				this.collections = data.collections || [];
				this.counts = data.counts || this.counts;
				this.months = data.months || [];
				this.extensions = data.extensions || [];
				this.pages = data.pagination?.pages || 1;
				this.media = append ? this.media.concat( data.media || [] ) : ( data.media || [] );
				this.renderCollections();
				this.renderFilters();
				this.renderMedia();
				if ( this.controller.uplinkMbeUploadError ) {
					this.$grid.prepend( $( '<p class="uplink-mbe-modal-message is-error" />' ).text( this.controller.uplinkMbeUploadError ) );
					this.controller.uplinkMbeUploadError = '';
				}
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

		renderFilters() {
			this.$typeFilter.val( this.mediaType );
			this.$extensionFilter.empty().append( $( '<option />' ).val( '' ).text( config.strings.allExtensions ) );
			this.extensions.forEach( ( item ) => this.$extensionFilter.append( $( '<option />' ).val( item.value ).text( item.label ) ) );
			this.$extensionFilter.val( this.extension );
			this.$dateFilter.empty().append( $( '<option />' ).val( '' ).text( config.strings.allDates ) );
			this.months.forEach( ( item ) => this.$dateFilter.append( $( '<option />' ).val( item.value ).text( item.label ) ) );
			this.$dateFilter.val( this.date );
			this.$clearFilters.prop( 'disabled', ! ( this.mediaType || this.extension || this.date || this.search ) );
		},

		renderCollections() {
			this.$collections.empty();
			this.$collections.append(
				$( '<h3 class="uplink-mbe-modal-collections-title" />' ).text( config.strings.collections )
			);

			const special = $( '<div class="uplink-mbe-modal-special-collections" />' ).append(
				this.collectionButton( config.strings.allMedia, 'all', 0, this.counts.all, 'format-gallery' ),
				this.collectionButton( config.strings.uncategorized, 'uncategorized', 0, this.counts.uncategorized, 'category' )
			);
			const list = $( '<ul class="uplink-mbe-modal-collection-list" />' );

			this.collections.filter( ( item ) => 0 === Number( item.parent ) ).forEach( ( item ) => {
				const children = this.collections.filter( ( child ) => Number( child.parent ) === Number( item.id ) );
				const collapsed = this.collapsedCollections.has( Number( item.id ) );
				const listItem = $( '<li class="uplink-mbe-modal-collection-item" />' ).toggleClass( 'is-collapsed', collapsed );
				const row = $( '<div class="uplink-mbe-modal-collection-row" />' );

				if ( children.length ) {
					const childListId = `uplink-mbe-modal-subcollections-${ item.id }`;
					row.append(
						$( '<button type="button" class="uplink-mbe-modal-collection-toggle" />' )
							.attr( {
								'data-collection': item.id,
								'aria-expanded': collapsed ? 'false' : 'true',
								'aria-controls': childListId,
								'aria-label': collapsed ? config.strings.expandCollection : config.strings.collapseCollection,
							} )
							.append( $( '<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true" />' ) ),
						this.collectionButton( item.name, 'collection', item.id, this.collectionCount( item, true ), null )
					);

					const childList = $( '<ul class="uplink-mbe-modal-subcollection-list" />' ).attr( 'id', childListId );
					if ( collapsed ) {
						childList.attr( 'hidden', 'hidden' );
					}
					children.forEach( ( child ) => {
						childList.append(
							$( '<li />' ).append(
								this.collectionButton( child.name, 'collection', child.id, this.collectionCount( child ), 'category' )
							)
						);
					} );
					listItem.append( row, childList );
				} else {
					row.append(
						$( '<span class="uplink-mbe-modal-collection-toggle" aria-hidden="true" />' ),
						this.collectionButton( item.name, 'collection', item.id, this.collectionCount( item ), 'category' )
					);
					listItem.append( row );
				}
				list.append( listItem );
			} );

			this.$collections.append( special, list );
		},

		collectionButton( label, filter, collection, count, icon ) {
			const active = this.filter === filter && this.collection === collection;
			const folderIcon = 'collection' === filter && null !== icon;
			const displayIcon = folderIcon ? ( active ? 'open-folder' : 'category' ) : icon;
			const button = $( '<button type="button" class="uplink-mbe-modal-collection" />' )
				.toggleClass( 'is-active', active )
				.toggleClass( 'has-icon', Boolean( displayIcon ) )
				.attr( {
					'data-filter': filter,
					'data-collection': collection,
					'aria-pressed': active ? 'true' : 'false',
				} );

			if ( displayIcon ) {
				button.append( $( `<span class="dashicons dashicons-${ displayIcon }" aria-hidden="true" />` ) );
			}

			button.append( $( '<span class="uplink-mbe-modal-collection-name" />' ).text( label ) );

			if ( null !== count && undefined !== count && '' !== String( count ) ) {
				button.append(
					$( '<span class="uplink-mbe-modal-collection-count" aria-hidden="true" />' ).text( count )
				);
			}
			return button;
		},

		collectionCount( collection, hasChildren = false ) {
			const direct = Number( collection.count ) || 0;
			const total = Number.isFinite( Number( collection.totalCount ) ) ? Number( collection.totalCount ) : direct;
			if ( ! hasChildren || 'direct' === config.parentCountDisplay ) {
				return direct;
			}
			if ( 'direct_total' === config.parentCountDisplay ) {
				return `${ direct }/${ total }`;
			}
			return total;
		},

		toggleCollection( event ) {
			event.preventDefault();
			event.stopPropagation();
			const collection = Number( event.currentTarget.dataset.collection );
			if ( this.collapsedCollections.has( collection ) ) {
				this.collapsedCollections.delete( collection );
			} else {
				this.collapsedCollections.add( collection );
			}
			this.renderCollections();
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
			this.controller.uplinkMbeCollectionFilter = this.filter;
			this.controller.uplinkMbeCollectionId = this.collection;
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

		changeTypeFilter( event ) {
			this.mediaType = event.currentTarget.value;
			this.resetAndFetch();
		},

		changeExtensionFilter( event ) {
			this.extension = event.currentTarget.value;
			this.resetAndFetch();
		},

		changeDateFilter( event ) {
			this.date = event.currentTarget.value;
			this.resetAndFetch();
		},

		clearFilters() {
			this.mediaType = '';
			this.extension = '';
			this.date = '';
			this.search = '';
			this.$( '#uplink-mbe-modal-search-input' ).val( '' );
			this.resetAndFetch();
		},

		resetAndFetch() {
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
			this.listenTo( wp.Uploader.queue, 'add', function ( attachment ) {
				watchUpload( this, attachment );
			} );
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
