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

	function filePlaceholder( media ) {
		const group = ( media.mime || '' ).split( '/' )[ 0 ];
		const extension = ( media.filename || '' ).split( '.' ).pop() || media.fileType || 'file';
		const artwork = {
			video: '<rect x="9" y="14" width="35" height="36" rx="4"/><path d="m44 27 11-7v24l-11-7z"/><path d="m25 24 12 8-12 8z"/>',
			audio: '<path d="M24 45V17l27-5v28"/><circle cx="17" cy="46" r="7"/><circle cx="44" cy="41" r="7"/><path d="M24 24l27-5"/>',
			application: '<path d="M17 7h20l12 12v38H17z"/><path d="M37 7v12h12M24 31h18M24 39h18M24 47h12"/>',
			text: '<path d="M17 7h20l12 12v38H17z"/><path d="M37 7v12h12M24 29h18M24 37h18M24 45h14"/>',
		};
		return $( '<span class="uplink-mbe-modal-file-placeholder" />' ).append(
			$( '<svg viewBox="0 0 64 64" aria-hidden="true" />' ).html( artwork[ group ] || artwork.application ),
			$( '<strong />' ).text( extension )
		);
	}

	function applyFrameTheme( frame ) {
		const apply = () => {
			const appearance = [ 'light', 'dark', 'auto' ].includes( config.appearance ) ? config.appearance : 'auto';
			const $modal = frame.$el?.closest( '.media-modal' );
			if ( ! $modal?.length ) {
				return false;
			}

			$modal
				.removeClass( 'uplink-mbe-theme-light uplink-mbe-theme-dark uplink-mbe-theme-auto' )
				.addClass( `uplink-mbe-frame uplink-mbe-theme-${ appearance }` )
				.toggleClass( 'uplink-mbe-default-screen', Boolean( config.defaultMediaScreen ) );
			return true;
		};

		if ( ! apply() ) {
			window.requestAnimationFrame( apply );
		}
	}

	async function refreshAfterUpload( frame, attachment ) {
		const id = Number( attachment.get( 'id' ) || attachment.id );
		if ( ! id ) {
			return;
		}
		if ( 'function' === typeof frame.uplinkMbeHandleCreatedAttachment ) {
			await frame.uplinkMbeHandleCreatedAttachment( id );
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
			'click .uplink-mbe-modal-select': 'toggleAttachment',
			'click .uplink-mbe-modal-item': 'inspectAttachment',
			'click .uplink-mbe-modal-inspector-close': 'closeInspector',
			'click .uplink-mbe-modal-inspector-previous': 'previousInspectorItem',
			'click .uplink-mbe-modal-inspector-next': 'nextInspectorItem',
			'click .uplink-mbe-modal-inspector-save': 'saveInspector',
			'click .uplink-mbe-modal-inspector-insert': 'insertInspected',
			'click .uplink-mbe-modal-inspector-tab': 'switchInspectorTab',
			'keydown .uplink-mbe-modal-inspector-tab': 'navigateInspectorTabs',
			'change .uplink-mbe-modal-inspector-decorative': 'toggleDecorative',
			'submit .uplink-mbe-modal-search': 'searchMedia',
			'change .uplink-mbe-modal-type-filter': 'changeTypeFilter',
			'change [data-uplink-mbe-filter]': 'changeAdvancedFilter',
			'click .uplink-mbe-modal-filter-toggle': 'toggleFilterPanel',
			'click .uplink-mbe-modal-filter-close': 'closeFilterPanel',
			'click .uplink-mbe-modal-clear-filters': 'clearFilters',
		},

		initialize( options ) {
			this.controller = options.controller;
			this.selection = this.controller.state().get( 'selection' );
			this.filter = this.controller.uplinkMbeCollectionFilter || 'all';
			this.collectionId = Number( this.controller.uplinkMbeCollectionId ) || 0;
			// Instant Images refreshes the active WordPress media view through this
			// collection method before selecting the imported attachment.
			this.collection = { _requery: () => this.resetAndFetch() };
			this.controller.uplinkMbeCollectionsView = this;
			this.search = '';
			this.page = 1;
			this.pages = 1;
			this.media = [];
			this.collections = [];
			this.counts = { all: 0, uncategorized: 0 };
			this.mimeTypes = [];
			this.uploaders = [];
			this.mimeSubtype = '';
			this.uploadedBy = '';
			this.attachmentStatus = '';
			this.uploadedFrom = '';
			this.uploadedTo = '';
			this.widthMin = '';
			this.widthMax = '';
			this.heightMin = '';
			this.heightMax = '';
			this.fileSizeMin = '';
			this.fileSizeMax = '';
			this.missingAlt = false;
			this.collapsedCollections = new Set();
			this.loading = false;
			this.requestId = 0;
			this.inspectedId = 0;
			this.inspectorTab = 'details';

			const library = this.controller.state().get( 'library' );
			const type = library?.props?.get( 'type' );
			this.mediaType = 'string' === typeof type ? type : '';
			if ( this.selection ) {
				this.listenTo( this.selection, 'add remove', this.updateSelected );
				this.listenTo( this.selection, 'reset', this.handleExternalSelection );
			}
		},

		render() {
			applyFrameTheme( this.controller );
			this.controller.$el.closest( '.media-modal' ).addClass( 'uplink-mbe-collections-active' );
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
			this.$filterToggle = $( '<button type="button" class="button uplink-mbe-modal-filter-toggle" aria-expanded="false" aria-controls="uplink-mbe-modal-filter-panel" />' )
				.attr( 'aria-label', config.strings.filter )
				.append( $( '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"></path></svg>' ), $( '<span class="uplink-mbe-modal-filter-count" hidden />' ) );
			this.$filterPanel = $( '<div id="uplink-mbe-modal-filter-panel" class="uplink-mbe-modal-filter-panel" hidden />' );
			this.$clearFilters = $( '<button type="button" class="button uplink-mbe-modal-clear-filters" />' ).text( config.strings.clearFilters );
			this.$filterPanel.append( $( '<div class="uplink-mbe-modal-filter-heading" />' ).append( $( '<h3 />' ).text( config.strings.filter ), $( '<div class="uplink-mbe-modal-filter-heading-actions" />' ).append( this.$clearFilters, $( '<button type="button" class="uplink-mbe-modal-filter-close" aria-label="Close filters">×</button>' ) ) ) );
			const filterGrid = $( '<div class="uplink-mbe-modal-filter-grid" />' );
			const filterField = ( label, control ) => $( '<label />' ).append( $( '<span />' ).text( label ), control );
			const rangeField = ( label, key ) => {
				const minimum = $( '<input type="number" min="0" />' ).attr( { placeholder: config.strings.minimum, 'aria-label': `${ label }: ${ config.strings.minimum }`, 'data-uplink-mbe-filter': `${ key }Min` } );
				const maximum = $( '<input type="number" min="0" />' ).attr( { placeholder: config.strings.maximum, 'aria-label': `${ label }: ${ config.strings.maximum }`, 'data-uplink-mbe-filter': `${ key }Max` } );
				if ( 'fileSize' === key ) minimum.add( maximum ).attr( 'step', '0.1' );
				this[ `$${ key }MinFilter` ] = minimum;
				this[ `$${ key }MaxFilter` ] = maximum;
				return $( '<fieldset class="uplink-mbe-modal-filter-range" />' ).append( $( '<legend />' ).text( label ), $( '<div />' ).append( minimum, maximum ) );
			};
			this.$typeFilter = $( '<select class="uplink-mbe-modal-type-filter" />' ).attr( 'aria-label', config.strings.filterByType );
			[
				[ '', config.strings.all ],
				[ 'image', config.strings.images ],
				[ 'audio', config.strings.audio ],
				[ 'video', config.strings.video ],
				[ 'application', config.strings.documents ],
			].forEach( ( option ) => this.$typeFilter.append( $( '<option />' ).val( option[ 0 ] ).text( option[ 1 ] ) ) );
			this.$mimeFilter = $( '<select data-uplink-mbe-filter="mimeSubtype" />' );
			this.$uploaderFilter = $( '<select data-uplink-mbe-filter="uploadedBy" />' );
			this.$attachmentStatusFilter = $( '<select data-uplink-mbe-filter="attachmentStatus" />' ).append( $( '<option />' ).val( '' ).text( config.strings.all ), $( '<option />' ).val( 'attached' ).text( config.strings.attached ), $( '<option />' ).val( 'unattached' ).text( config.strings.unattached ) );
			this.$uploadedFromFilter = $( '<input type="date" data-uplink-mbe-filter="uploadedFrom" />' );
			this.$uploadedToFilter = $( '<input type="date" data-uplink-mbe-filter="uploadedTo" />' );
			this.$missingAltFilter = $( '<input type="checkbox" data-uplink-mbe-filter="missingAlt" />' );
			filterGrid.append(
				filterField( config.strings.mediaType, this.$typeFilter ),
				filterField( config.strings.mimeSubtype, this.$mimeFilter ),
				filterField( config.strings.uploadedBy, this.$uploaderFilter ),
				filterField( config.strings.attachmentStatus, this.$attachmentStatusFilter ),
				filterField( config.strings.uploadedFrom, this.$uploadedFromFilter ),
				filterField( config.strings.uploadedTo, this.$uploadedToFilter ),
				rangeField( config.strings.widthPixels, 'width' ),
				rangeField( config.strings.heightPixels, 'height' ),
				rangeField( config.strings.fileSizeMb, 'fileSize' ),
				$( '<label class="uplink-mbe-modal-filter-check" />' ).append( $( '<span />' ).text( config.strings.missingAltText ), this.$missingAltFilter )
			);
			this.$filterPanel.append( filterGrid );
			filters.append( this.$filterToggle, this.$filterPanel );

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
			this.$inspector = $( '<aside id="uplink-mbe-modal-asset-inspector" class="uplink-mbe-modal-inspector" hidden />' );
			this.$inspectorHeader = $( '<header class="uplink-mbe-modal-inspector-header" />' ).append(
				$( '<strong />' ).text( config.strings.attachmentDetails ),
				$( '<span class="uplink-mbe-modal-inspector-position" />' ),
				$( '<button type="button" class="uplink-mbe-modal-inspector-nav uplink-mbe-modal-inspector-previous" />' ).attr( 'aria-label', config.strings.previousAttachment ).text( '‹' ),
				$( '<button type="button" class="uplink-mbe-modal-inspector-nav uplink-mbe-modal-inspector-next" />' ).attr( 'aria-label', config.strings.nextAttachment ).text( '›' ),
				$( '<button type="button" class="uplink-mbe-modal-inspector-nav uplink-mbe-modal-inspector-close" />' ).attr( 'aria-label', config.strings.close ).text( '×' )
			);
			this.$inspectorPreview = $( '<div class="uplink-mbe-modal-inspector-preview" />' );
			this.$inspectorFilename = $( '<strong class="uplink-mbe-modal-inspector-filename" />' );
			this.$inspectorTitle = $( '<input type="text" class="uplink-mbe-modal-inspector-title" />' );
			this.$inspectorAlt = $( '<textarea rows="3" class="uplink-mbe-modal-inspector-alt" />' );
			this.$inspectorDecorative = $( '<input type="checkbox" class="uplink-mbe-modal-inspector-decorative" />' );
			this.$inspectorCaption = $( '<textarea rows="3" class="uplink-mbe-modal-inspector-caption" />' );
			this.$inspectorDescription = $( '<textarea rows="4" class="uplink-mbe-modal-inspector-description" />' );
			this.$inspectorNotice = $( '<p class="uplink-mbe-modal-inspector-notice" aria-live="polite" />' );
			this.$inspectorInsert = $( '<button type="button" class="button button-primary uplink-mbe-modal-inspector-insert" />' ).text( this.actionLabel() );
			const field = ( label, control ) => $( '<label class="uplink-mbe-modal-inspector-field" />' ).append( $( '<span />' ).text( label ), control );
			this.$inspectorTabs = $( '<div class="uplink-mbe-modal-inspector-tabs" role="tablist" />' ).attr( 'aria-label', config.strings.attachmentMetadata );
			this.$inspectorDetailsTab = $( '<button type="button" id="uplink-mbe-modal-inspector-details-tab" class="uplink-mbe-modal-inspector-tab" role="tab" data-tab="details" aria-controls="uplink-mbe-modal-inspector-details-panel" />' ).text( config.strings.details );
			this.$inspectorFileTab = $( '<button type="button" id="uplink-mbe-modal-inspector-file-tab" class="uplink-mbe-modal-inspector-tab" role="tab" data-tab="file" aria-controls="uplink-mbe-modal-inspector-file-panel" />' ).text( config.strings.fileInfo );
			this.$inspectorExifTab = $( '<button type="button" id="uplink-mbe-modal-inspector-exif-tab" class="uplink-mbe-modal-inspector-tab" role="tab" data-tab="exif" aria-controls="uplink-mbe-modal-inspector-exif-panel" />' ).text( config.strings.exif );
			this.$inspectorTabs.append( this.$inspectorDetailsTab, this.$inspectorFileTab, this.$inspectorExifTab );
			this.$inspectorDetailsPanel = $( '<div id="uplink-mbe-modal-inspector-details-panel" class="uplink-mbe-modal-inspector-panel uplink-mbe-modal-inspector-details-panel" role="tabpanel" aria-labelledby="uplink-mbe-modal-inspector-details-tab" />' ).append(
				$( '<div class="uplink-mbe-modal-inspector-file-name" />' ).append(
					$( '<span />' ).text( config.strings.fileName ),
					this.$inspectorFilename
				),
				field( config.strings.title, this.$inspectorTitle ),
				field( config.strings.altText, this.$inspectorAlt ),
				$( '<label class="uplink-mbe-modal-inspector-check" />' ).append( this.$inspectorDecorative, $( '<span />' ).text( config.strings.decorative ) ),
				field( config.strings.caption, this.$inspectorCaption ),
				field( config.strings.description, this.$inspectorDescription )
			);
			this.$inspectorFileList = $( '<dl class="uplink-mbe-modal-inspector-data-list" />' );
			this.$inspectorFilePanel = $( '<div id="uplink-mbe-modal-inspector-file-panel" class="uplink-mbe-modal-inspector-panel uplink-mbe-modal-inspector-metadata-panel" role="tabpanel" aria-labelledby="uplink-mbe-modal-inspector-file-tab" hidden />' ).append(
				this.$inspectorFileList
			);
			this.$inspectorExifList = $( '<dl class="uplink-mbe-modal-inspector-data-list" />' );
			this.$inspectorExifPanel = $( '<div id="uplink-mbe-modal-inspector-exif-panel" class="uplink-mbe-modal-inspector-panel" role="tabpanel" aria-labelledby="uplink-mbe-modal-inspector-exif-tab" hidden />' ).append( this.$inspectorExifList );
			this.$inspector.append(
				this.$inspectorHeader,
				this.$inspectorPreview,
				$( '<div class="uplink-mbe-modal-inspector-body" />' ).append(
					this.$inspectorTabs,
					this.$inspectorDetailsPanel,
					this.$inspectorFilePanel,
					this.$inspectorExifPanel,
					this.$inspectorNotice,
					$( '<div class="uplink-mbe-modal-inspector-actions" />' ).append(
						$( '<button type="button" class="button uplink-mbe-modal-inspector-save" />' ).text( config.strings.saveChanges ),
						this.$inspectorInsert
					)
				)
			);
			this.$content = $( '<div class="uplink-mbe-modal-content" />' ).append(
				$( '<aside class="uplink-mbe-modal-sidebar" />' ).append( this.$collections ),
				this.$results,
				this.$inspector
			);

			this.$el.append( header, this.$content );
			this.setInspectorTab( 'details' );
			this.updateSelected();
			this.fetchMedia( false );
			return this;
		},

		remove() {
			this.controller.$el.closest( '.media-modal' ).removeClass( 'uplink-mbe-collections-active uplink-mbe-has-selection' );
			return wp.media.View.prototype.remove.apply( this, arguments );
		},

		actionLabel() {
			const label = this.controller.$el
				.find( '.media-frame-toolbar .media-button-select, .media-frame-toolbar .media-button-insert' )
				.first()
				.text()
				.trim();
			const isFeaturedImage = /featured image/i.test( label );
			const isReplacingFeaturedImage = isFeaturedImage && this.selection?.length && ! this.selection.get( this.inspectedId );
			if ( isReplacingFeaturedImage ) return config.strings.replaceFeaturedImage;
			return label || config.strings.insertMedia;
		},

		setInspectorTab( requestedTab, moveFocus = false ) {
			const exifAvailable = ! this.$inspectorExifTab.prop( 'hidden' );
			const activeTab = 'file' === requestedTab || ( 'exif' === requestedTab && exifAvailable ) ? requestedTab : 'details';
			const tabs = [
				[ 'details', this.$inspectorDetailsTab, this.$inspectorDetailsPanel ],
				[ 'file', this.$inspectorFileTab, this.$inspectorFilePanel ],
				[ 'exif', this.$inspectorExifTab, this.$inspectorExifPanel ],
			];

			tabs.forEach( ( [ name, $tab, $panel ] ) => {
				const selected = name === activeTab;
				$tab.attr( {
					'aria-selected': selected ? 'true' : 'false',
					tabindex: selected ? '0' : '-1',
				} );
				$panel.prop( 'hidden', ! selected );
			} );

			this.inspectorTab = activeTab;
			if ( moveFocus ) {
				const active = tabs.find( ( [ name ] ) => name === activeTab );
				active?.[ 1 ]?.trigger( 'focus' );
			}
		},

		switchInspectorTab( event ) {
			event.preventDefault();
			this.setInspectorTab( event.currentTarget.dataset.tab, true );
		},

		navigateInspectorTabs( event ) {
			if ( ! [ 'ArrowLeft', 'ArrowRight', 'Home', 'End' ].includes( event.key ) ) return;
			const tabs = this.$inspectorTabs.find( '.uplink-mbe-modal-inspector-tab' ).filter( ':visible' ).toArray();
			const current = tabs.indexOf( event.currentTarget );
			if ( current < 0 ) return;

			let next = current;
			if ( 'Home' === event.key ) next = 0;
			if ( 'End' === event.key ) next = tabs.length - 1;
			if ( 'ArrowLeft' === event.key ) next = ( current - 1 + tabs.length ) % tabs.length;
			if ( 'ArrowRight' === event.key ) next = ( current + 1 ) % tabs.length;
			event.preventDefault();
			this.setInspectorTab( tabs[ next ].dataset.tab, true );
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
					collection: this.collectionId,
					page: this.page,
					search: this.search,
					type: this.mediaType,
					mime_subtype: this.mimeSubtype,
					uploaded_by: this.uploadedBy,
					attachment_status: this.attachmentStatus,
					uploaded_from: this.uploadedFrom,
					uploaded_to: this.uploadedTo,
					width_min: this.widthMin,
					width_max: this.widthMax,
					height_min: this.heightMin,
					height_max: this.heightMax,
					file_size_min: this.fileSizeMin,
					file_size_max: this.fileSizeMax,
					missing_alt: this.missingAlt ? '1' : '',
				} );
				if ( requestId !== this.requestId ) {
					return;
				}
				this.collections = data.collections || [];
				this.counts = data.counts || this.counts;
				this.mimeTypes = data.mimeTypes || [];
				this.uploaders = data.uploaders || [];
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
			this.$mimeFilter.empty().append( $( '<option />' ).val( '' ).text( config.strings.all ) );
			this.mimeTypes.filter( ( item ) => ! this.mediaType || item.type === this.mediaType ).forEach( ( item ) => this.$mimeFilter.append( $( '<option />' ).val( item.value ).text( item.label ) ) );
			this.$mimeFilter.val( this.mimeSubtype );
			this.$uploaderFilter.empty().append( $( '<option />' ).val( '' ).text( config.strings.all ) );
			this.uploaders.forEach( ( item ) => this.$uploaderFilter.append( $( '<option />' ).val( String( item.value ) ).text( item.label ) ) );
			this.$uploaderFilter.val( String( this.uploadedBy ) );
			this.$attachmentStatusFilter.val( this.attachmentStatus );
			this.$uploadedFromFilter.val( this.uploadedFrom );
			this.$uploadedToFilter.val( this.uploadedTo );
			this.$widthMinFilter.val( this.widthMin );
			this.$widthMaxFilter.val( this.widthMax );
			this.$heightMinFilter.val( this.heightMin );
			this.$heightMaxFilter.val( this.heightMax );
			this.$fileSizeMinFilter.val( this.fileSizeMin );
			this.$fileSizeMaxFilter.val( this.fileSizeMax );
			this.$missingAltFilter.prop( 'checked', this.missingAlt );
			const filterCount = this.activeFilterCount();
			this.$clearFilters.prop( 'disabled', ! filterCount );
			this.$filterToggle.toggleClass( 'is-active', Boolean( filterCount ) );
			this.$filterToggle.find( '.uplink-mbe-modal-filter-count' ).text( filterCount || '' ).prop( 'hidden', ! filterCount );
		},

		activeFilterCount() {
			return [ this.mediaType, this.mimeSubtype, this.uploadedBy, this.attachmentStatus, this.uploadedFrom, this.uploadedTo, this.widthMin || this.widthMax, this.heightMin || this.heightMax, this.fileSizeMin || this.fileSizeMax, this.missingAlt ].filter( Boolean ).length;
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
			const active = this.filter === filter && this.collectionId === collection;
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
				const card = $( '<article class="uplink-mbe-modal-item" />' )
					.toggleClass( 'is-selected', selected )
					.attr( {
						'data-id': media.id,
					} );
				const thumbnail = media.isImage || media.hasPreview
					? $( '<img />' ).attr( { src: media.thumbnail, alt: media.alt || '' } ).css( { 'object-fit': 'cover' } )
					: filePlaceholder( media );
				const thumb = $( '<button type="button" class="uplink-mbe-modal-thumb uplink-mbe-modal-inspect" />' ).attr( { 'data-id': media.id, 'aria-label': `${ config.strings.attachmentDetails }: ${ media.title }` } ).append( thumbnail );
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
				if ( Array.isArray( media.exif ) && media.exif.length ) {
					footer.append(
						$( '<span class="uplink-mbe-modal-exif-status" role="img" />' )
							.attr( { 'aria-label': config.strings.exifAvailable, title: config.strings.exifAvailable } )
							.append( $( '<img alt="" aria-hidden="true" />' ).attr( 'src', config.exifIconUrl ) )
					);
				}
				const selectButton = $( '<button type="button" class="uplink-mbe-modal-select" />' ).attr( {
					'data-id': media.id,
					'aria-label': label,
					'aria-pressed': selected ? 'true' : 'false',
				} ).append( $( '<span class="uplink-mbe-modal-item-check dashicons dashicons-yes-alt" aria-hidden="true" />' ) );
				card.append(
					thumb,
					details,
					footer,
					selectButton
				);
				this.$grid.append( card );
			} );
		},

		inspectAttachment( event ) {
			event.preventDefault();
			event.stopPropagation();
			this.showInspector( Number( event.currentTarget.dataset.id ) );
		},

		showInspector( id ) {
			const media = this.media.find( ( item ) => Number( item.id ) === Number( id ) );
			if ( ! media ) return;
			const opening = ! this.inspectedId;
			this.inspectedId = Number( id );
			const index = this.media.indexOf( media );
			this.$inspector.removeAttr( 'hidden' );
			this.$content.addClass( 'has-inspector' );
			this.$el.addClass( 'has-asset-inspector' );
			this.$inspectorPreview.empty().append(
				media.isImage || media.hasPreview
					? $( '<img />' ).attr( { src: media.isImage ? ( media.url || media.thumbnail ) : media.thumbnail, alt: media.alt || '' } )
					: filePlaceholder( media )
			);
			this.$inspectorFilename.text( media.filename || media.title );
			this.$inspectorTitle.val( media.title || '' );
			this.$inspectorAlt.val( media.alt || '' );
			this.$inspectorDecorative.prop( 'checked', Boolean( media.decorative ) );
			this.$inspectorAlt.prop( 'disabled', Boolean( media.decorative ) );
			this.$inspectorCaption.val( media.caption || '' );
			this.$inspectorDescription.val( media.description || '' );
			const row = ( label, value ) => $( '<div />' ).append(
				$( '<dt />' ).text( label ),
				$( '<dd />' ).text( value || '—' )
			);
			const collectionNames = ( media.collections || [] )
				.map( ( collectionId ) => this.collections.find( ( collection ) => Number( collection.id ) === Number( collectionId ) )?.name )
				.filter( Boolean );
			this.$inspectorFileList.empty().append(
				row( config.strings.fileName, media.filename ),
				row( config.strings.filePath, media.filePath ),
				row( config.strings.fileType, media.mime || media.fileType ),
				row( config.strings.dimensions, media.dimensions ),
				row( config.strings.fileSize, media.fileSize ),
				row( config.strings.uploadedBy, media.author ),
				row( config.strings.uploaded, media.date ),
				row( config.strings.collections, collectionNames.join( ', ' ) || config.strings.uncategorized ),
				row( config.strings.attachmentId, media.id )
			);
			const exif = Array.isArray( media.exif ) ? media.exif : [];
			this.$inspectorExifList.empty();
			exif.forEach( ( item ) => this.$inspectorExifList.append( row( item.label, item.value ) ) );
			this.$inspectorExifTab.prop( 'hidden', ! exif.length );
			this.$inspectorNotice.text( '' ).removeClass( 'is-error' );
			this.$inspectorInsert.text( this.actionLabel() );
			this.$inspectorHeader.find( '.uplink-mbe-modal-inspector-position' ).text( `${ index + 1 } of ${ this.media.length }` );
			this.$inspectorHeader.find( '.uplink-mbe-modal-inspector-previous' ).prop( 'disabled', index <= 0 );
			this.$inspectorHeader.find( '.uplink-mbe-modal-inspector-next' ).prop( 'disabled', index >= this.media.length - 1 );
			this.setInspectorTab( opening ? 'details' : this.inspectorTab );
		},

		closeInspector() {
			this.inspectedId = 0;
			this.$inspector.attr( 'hidden', 'hidden' );
			this.$content.removeClass( 'has-inspector' );
			this.$el.removeClass( 'has-asset-inspector' );
		},

		previousInspectorItem() {
			const index = this.media.findIndex( ( item ) => Number( item.id ) === this.inspectedId );
			if ( index > 0 ) this.showInspector( this.media[ index - 1 ].id );
		},

		nextInspectorItem() {
			const index = this.media.findIndex( ( item ) => Number( item.id ) === this.inspectedId );
			if ( index >= 0 && index < this.media.length - 1 ) this.showInspector( this.media[ index + 1 ].id );
		},

		toggleDecorative() {
			this.$inspectorAlt.prop( 'disabled', this.$inspectorDecorative.prop( 'checked' ) );
			if ( this.$inspectorDecorative.prop( 'checked' ) ) this.$inspectorAlt.val( '' );
		},

		async saveInspector() {
			if ( ! this.inspectedId ) return;
			try {
				const data = await request( 'uplink_mbe_update_attachment', {
					attachment_id: this.inspectedId,
					title: this.$inspectorTitle.val(),
					alt_text: this.$inspectorAlt.val(),
					decorative: this.$inspectorDecorative.prop( 'checked' ) ? '1' : '0',
					caption: this.$inspectorCaption.val(),
					description: this.$inspectorDescription.val(),
				} );
				const index = this.media.findIndex( ( item ) => Number( item.id ) === this.inspectedId );
				if ( index >= 0 ) this.media[ index ] = data;
				this.$inspectorNotice.text( config.strings.saved );
				this.renderMedia();
				this.showInspector( this.inspectedId );
				this.$inspectorNotice.text( config.strings.saved );
			} catch ( error ) {
				this.$inspectorNotice.text( error.message ).addClass( 'is-error' );
			}
		},

		insertInspected( event ) {
			event.preventDefault();
			if ( ! this.inspectedId || ! this.selection ) return;

			const attachment = wp.media.attachment( this.inspectedId );
			const insert = () => {
				this.selection.reset( [ attachment ] );
				this.updateSelected();

				const $insertButton = this.controller.$el
					.find( '.media-frame-toolbar .media-button-select, .media-frame-toolbar .media-button-insert' )
					.filter( ':visible' )
					.first();
				if ( $insertButton.length ) {
					$insertButton.trigger( 'click' );
					return;
				}

				this.controller.close();
				this.controller.state().trigger( 'select' );
				this.controller.reset();
			};

			if ( attachment.get( 'url' ) ) {
				insert();
			} else {
				attachment.fetch().done( insert ).fail( () => {
					this.$inspectorNotice.text( config.strings.error ).addClass( 'is-error' );
				} );
			}
		},

		selectCollection( event ) {
			this.filter = event.currentTarget.dataset.filter;
			this.collectionId = Number( event.currentTarget.dataset.collection ) || 0;
			this.controller.uplinkMbeCollectionFilter = this.filter;
			this.controller.uplinkMbeCollectionId = this.collectionId;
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
			if ( this.mimeSubtype && ! this.mimeSubtype.startsWith( `${ this.mediaType }/` ) ) this.mimeSubtype = '';
			this.resetAndFetch();
		},

		changeAdvancedFilter( event ) {
			const key = event.currentTarget.dataset.uplinkMbeFilter;
			this[ key ] = 'checkbox' === event.currentTarget.type ? event.currentTarget.checked : event.currentTarget.value;
			this.resetAndFetch();
		},

		toggleFilterPanel() {
			const open = 'true' !== this.$filterToggle.attr( 'aria-expanded' );
			this.$filterToggle.attr( 'aria-expanded', open ? 'true' : 'false' );
			this.$filterPanel.prop( 'hidden', ! open );
		},

		closeFilterPanel() {
			this.$filterToggle.attr( 'aria-expanded', 'false' ).trigger( 'focus' );
			this.$filterPanel.prop( 'hidden', true );
		},

		clearFilters() {
			this.mediaType = '';
			this.mimeSubtype = '';
			this.uploadedBy = '';
			this.attachmentStatus = '';
			this.uploadedFrom = '';
			this.uploadedTo = '';
			this.widthMin = '';
			this.widthMax = '';
			this.heightMin = '';
			this.heightMax = '';
			this.fileSizeMin = '';
			this.fileSizeMax = '';
			this.missingAlt = false;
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
			event.preventDefault();
			event.stopPropagation();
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
			this.controller.$el.closest( '.media-modal' ).toggleClass( 'uplink-mbe-has-selection', Boolean( this.selection?.length ) );
			if ( this.$inspectorInsert && this.inspectedId ) this.$inspectorInsert.text( this.actionLabel() );
			if ( ! this.$grid ) return;
			this.$grid.find( '.uplink-mbe-modal-item' ).each( ( index, element ) => {
				const selected = Boolean( this.selection?.get( Number( element.dataset.id ) ) );
				$( element ).toggleClass( 'is-selected', selected ).find( '.uplink-mbe-modal-select' ).attr( 'aria-pressed', selected ? 'true' : 'false' );
			} );
		},

		handleExternalSelection() {
			this.updateSelected();
			const attachment = this.selection?.first();
			const id = Number( attachment?.get( 'id' ) || attachment?.id );
			if ( ! id ) return;

			if ( 'function' === typeof this.controller.uplinkMbeHandleCreatedAttachment ) {
				this.controller.uplinkMbeHandleCreatedAttachment( id );
				return;
			}

			this.revealExternalAttachment( id );
		},

		async revealExternalAttachment( id ) {
			this.filter = 'all';
			this.collectionId = 0;
			this.controller.uplinkMbeCollectionFilter = 'all';
			this.controller.uplinkMbeCollectionId = 0;
			this.search = '';
			this.mediaType = '';
			this.mimeSubtype = '';
			this.uploadedBy = '';
			this.attachmentStatus = '';
			this.uploadedFrom = '';
			this.uploadedTo = '';
			this.widthMin = '';
			this.widthMax = '';
			this.heightMin = '';
			this.heightMax = '';
			this.fileSizeMin = '';
			this.fileSizeMax = '';
			this.missingAlt = false;
			this.page = 1;
			this.media = [];
			this.$( '#uplink-mbe-modal-search-input' ).val( '' );

			await this.fetchMedia( false );
			if ( ! this.media.some( ( item ) => Number( item.id ) === id ) ) {
				try {
					const media = await request( 'uplink_mbe_get_attachment', { attachment_id: id } );
					this.media.unshift( media );
					this.renderMedia();
				} catch ( error ) {
					this.$grid.prepend( $( '<p class="uplink-mbe-modal-message is-error" />' ).text( error.message ) );
					return;
				}
			}
			this.showInspector( id );
		},
	} );

	const selectPrototype = wp.media.view.MediaFrame.Select.prototype;
	if ( ! selectPrototype.uplinkMbeCollectionsPatched ) {
		const originalBindHandlers = selectPrototype.bindHandlers;
		const originalBrowseRouter = selectPrototype.browseRouter;
		const originalBrowseContent = selectPrototype.browseContent;

		selectPrototype.bindHandlers = function () {
			originalBindHandlers.apply( this, arguments );
			this.on( 'open', function () {
				applyFrameTheme( this );
			}, this );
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
