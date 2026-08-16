( function () {
	'use strict';

	const config = window.uplinkMbeNativeMedia;
	const library = document.getElementById( 'uplink-mbe-native-library' );
	if ( ! config || ! library ) {
		return;
	}

	const elements = {
		wrap: document.querySelector( '.uplink-mbe-native-wrap' ),
		tree: document.getElementById( 'uplink-mbe-collection-tree' ),
		grid: document.getElementById( 'uplink-mbe-media-grid' ),
		gridSize: document.getElementById( 'uplink-mbe-grid-size' ),
		gridSizeValue: document.getElementById( 'uplink-mbe-grid-size-value' ),
		infoToggle: document.getElementById( 'uplink-mbe-info-toggle' ),
		infoPopup: document.getElementById( 'uplink-mbe-info-popup' ),
		pagination: document.getElementById( 'uplink-mbe-media-pagination' ),
		notice: document.getElementById( 'uplink-mbe-native-notice' ),
		searchForm: document.getElementById( 'uplink-mbe-media-search' ),
		searchInput: document.getElementById( 'uplink-mbe-search-input' ),
		selectionTools: document.getElementById( 'uplink-mbe-selection-tools' ),
		selectionCount: document.getElementById( 'uplink-mbe-selection-count' ),
		bulkCollection: document.getElementById( 'uplink-mbe-bulk-collection' ),
		bulkAdd: document.getElementById( 'uplink-mbe-bulk-add' ),
		bulkRemove: document.getElementById( 'uplink-mbe-bulk-remove' ),
		bulkClear: document.getElementById( 'uplink-mbe-bulk-clear' ),
		bulkDeselect: document.getElementById( 'uplink-mbe-bulk-deselect' ),
		bulkDelete: document.getElementById( 'uplink-mbe-bulk-delete' ),
		upload: document.getElementById( 'uplink-mbe-upload-media' ),
		newCollection: document.getElementById( 'uplink-mbe-new-collection' ),
		modal: document.getElementById( 'uplink-mbe-collection-modal' ),
		modalTitle: document.getElementById( 'uplink-mbe-modal-title' ),
		collectionForm: document.getElementById( 'uplink-mbe-collection-form' ),
		collectionId: document.getElementById( 'uplink-mbe-collection-id' ),
		collectionName: document.getElementById( 'uplink-mbe-collection-name' ),
		collectionParent: document.getElementById( 'uplink-mbe-collection-parent' ),
		attachmentModal: document.getElementById( 'uplink-mbe-attachment-modal' ),
		attachmentPreview: document.getElementById( 'uplink-mbe-attachment-preview' ),
		attachmentPrevious: document.getElementById( 'uplink-mbe-attachment-previous' ),
		attachmentNext: document.getElementById( 'uplink-mbe-attachment-next' ),
		attachmentTitle: document.getElementById( 'uplink-mbe-attachment-title' ),
		attachmentPosition: document.getElementById( 'uplink-mbe-attachment-position' ),
		attachmentNotice: document.getElementById( 'uplink-mbe-attachment-notice' ),
		attachmentPath: document.getElementById( 'uplink-mbe-attachment-path' ),
		attachmentCopy: document.getElementById( 'uplink-mbe-attachment-copy' ),
		attachmentType: document.getElementById( 'uplink-mbe-attachment-type' ),
		attachmentSize: document.getElementById( 'uplink-mbe-attachment-size' ),
		attachmentId: document.getElementById( 'uplink-mbe-attachment-id' ),
		attachmentAlt: document.getElementById( 'uplink-mbe-attachment-alt' ),
		attachmentDimensions: document.getElementById( 'uplink-mbe-attachment-dimensions' ),
		attachmentCollections: document.getElementById( 'uplink-mbe-attachment-collections' ),
		attachmentSaveAlt: document.getElementById( 'uplink-mbe-attachment-save-alt' ),
		attachmentEdit: document.getElementById( 'uplink-mbe-attachment-edit' ),
		attachmentDelete: document.getElementById( 'uplink-mbe-attachment-delete' ),
	};
	let attachmentTrigger = null;
	let currentAttachment = null;
	let attachmentNavigationBusy = false;
	let infiniteLoading = false;
	let infiniteObserver = null;
	let loadGeneration = 0;
	let selectionAnchor = -1;

	const state = {
		filter: 'all',
		collection: 0,
		page: 1,
		search: '',
		collections: [],
		media: [],
		counts: { all: 0, uncategorized: 0 },
		pagination: { page: 1, pages: 1, total: 0 },
		selected: new Set(),
	};

	function createElement( tag, className, text ) {
		const element = document.createElement( tag );
		if ( className ) {
			element.className = className;
		}
		if ( undefined !== text ) {
			element.textContent = text;
		}
		return element;
	}

	function applyGridSize( value, remember = true ) {
		const size = Math.max( 180, Math.min( 400, Math.round( Number( value ) / 10 ) * 10 ) );
		elements.wrap.style.setProperty( '--mbe-card-min', `${ size }px` );
		elements.gridSize.value = String( size );
		elements.gridSizeValue.value = `${ size }px`;
		elements.gridSizeValue.textContent = `${ size }px`;
		if ( remember ) {
			try {
				window.localStorage.setItem( 'uplinkMbeGridSize', String( size ) );
			} catch ( error ) {
				// Storage can be unavailable in privacy-restricted browser sessions.
			}
		}
	}

	function closeInfoPopup( restoreFocus = false ) {
		if ( elements.infoPopup.hidden ) {
			return;
		}
		elements.infoPopup.hidden = true;
		elements.infoToggle.setAttribute( 'aria-expanded', 'false' );
		if ( restoreFocus ) {
			elements.infoToggle.focus();
		}
	}

	function toggleInfoPopup() {
		const opening = elements.infoPopup.hidden;
		elements.infoPopup.hidden = ! opening;
		elements.infoToggle.setAttribute( 'aria-expanded', opening ? 'true' : 'false' );
	}

	async function request( action, data = {} ) {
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

	function showNotice( message, type = 'success' ) {
		const paragraph = elements.notice.querySelector( 'p' );
		elements.notice.className = `notice inline notice-${ type }`;
		paragraph.textContent = message;
		elements.notice.hidden = false;
		window.clearTimeout( showNotice.timeout );
		showNotice.timeout = window.setTimeout( () => {
			elements.notice.hidden = true;
		}, 5000 );
	}

	function showAttachmentNotice( message, type = 'success' ) {
		const paragraph = elements.attachmentNotice.querySelector( 'p' );
		elements.attachmentNotice.className = `uplink-mbe-attachment-notice is-${ type }`;
		elements.attachmentNotice.setAttribute( 'aria-live', 'error' === type ? 'assertive' : 'polite' );
		paragraph.textContent = message;
		elements.attachmentNotice.hidden = false;
		window.clearTimeout( showAttachmentNotice.timeout );
		showAttachmentNotice.timeout = window.setTimeout( () => {
			elements.attachmentNotice.hidden = true;
		}, 5000 );
	}

	function clearAttachmentNotice() {
		window.clearTimeout( showAttachmentNotice.timeout );
		elements.attachmentNotice.hidden = true;
		elements.attachmentNotice.querySelector( 'p' ).textContent = '';
	}

	function currentCollectionName() {
		const collection = state.collections.find( ( item ) => item.id === state.collection );
		return collection ? collection.name : '';
	}

	async function loadState() {
		if ( ! config.pagination ) {
			state.page = 1;
		}
		const generation = ++loadGeneration;
		elements.grid.replaceChildren( createElement( 'p', 'uplink-mbe-loading', config.strings.loading ) );
		try {
			const data = await request( 'uplink_mbe_native_state', {
				filter: state.filter,
				collection: state.collection,
				page: state.page,
				search: state.search,
			} );
			if ( generation !== loadGeneration ) {
				return;
			}
			applyStateData( data );
			state.selected.clear();
			selectionAnchor = -1;
			render();
		} catch ( error ) {
			if ( generation !== loadGeneration ) {
				return;
			}
			elements.grid.replaceChildren( createElement( 'p', 'uplink-mbe-empty', error.message ) );
			showNotice( error.message, 'error' );
		}
	}

	function applyStateData( data, append = false ) {
		state.collections = data.collections || [];
		if ( append ) {
			const existing = new Set( state.media.map( ( media ) => media.id ) );
			state.media = state.media.concat( ( data.media || [] ).filter( ( media ) => ! existing.has( media.id ) ) );
		} else {
			state.media = data.media || [];
		}
		state.counts = data.counts || state.counts;
		state.pagination = data.pagination || state.pagination;
		state.page = state.pagination.page || state.page;
	}

	function render() {
		renderTree();
		renderBulkCollections();
		renderGrid();
		renderPagination();
		updateSelectionTools();
	}

	function makeFilterButton( label, count, filter, collection = 0, icon = 'portfolio' ) {
		const button = createElement( 'button', 'uplink-mbe-collection-filter' );
		button.type = 'button';
		button.dataset.filter = filter;
		button.dataset.collection = String( collection );
		button.classList.toggle( 'is-active', state.filter === filter && state.collection === collection );
		if ( state.filter === filter && state.collection === collection ) {
			button.setAttribute( 'aria-current', 'page' );
		}

		const iconElement = createElement( 'span', `dashicons dashicons-${ icon }` );
		iconElement.setAttribute( 'aria-hidden', 'true' );
		button.append( iconElement, createElement( 'span', 'uplink-mbe-collection-name', label ), createElement( 'span', 'uplink-mbe-collection-count', String( count ) ) );
		button.addEventListener( 'click', () => selectFilter( filter, collection ) );
		return button;
	}

	function addDropTarget( element, collection, mode = 'add' ) {
		element.addEventListener( 'dragover', ( event ) => {
			event.preventDefault();
			element.classList.add( 'is-drop-target' );
		} );
		element.addEventListener( 'dragleave', () => element.classList.remove( 'is-drop-target' ) );
		element.addEventListener( 'drop', async ( event ) => {
			event.preventDefault();
			element.classList.remove( 'is-drop-target' );
			const transferred = event.dataTransfer.getData( 'text/plain' ).split( ',' ).map( Number ).filter( Boolean );
			const ids = transferred.length ? transferred : Array.from( state.selected );
			if ( ids.length ) {
				await assignMedia( ids, collection, mode );
			}
		} );
	}

	function renderTree() {
		elements.tree.replaceChildren();

		const special = createElement( 'div', 'uplink-mbe-special-collections' );
		special.append( makeFilterButton( config.strings.allMedia, state.counts.all, 'all', 0, 'format-gallery' ) );
		const uncategorized = makeFilterButton( config.strings.uncategorized, state.counts.uncategorized, 'uncategorized', 0, 'open-folder' );
		addDropTarget( uncategorized, 0, 'clear' );
		special.append( uncategorized );
		elements.tree.append( special );

		const list = createElement( 'ul', 'uplink-mbe-collection-list' );
		state.collections.filter( ( item ) => 0 === item.parent ).forEach( ( collection ) => {
			const item = createElement( 'li', 'uplink-mbe-collection-item' );
			item.append( collectionRow( collection ) );
			const children = state.collections.filter( ( child ) => child.parent === collection.id );
			if ( children.length ) {
				const childList = createElement( 'ul', 'uplink-mbe-subcollection-list' );
				children.forEach( ( child ) => {
					const childItem = createElement( 'li', 'uplink-mbe-collection-item' );
					childItem.append( collectionRow( child ) );
					childList.append( childItem );
				} );
				item.append( childList );
			}
			list.append( item );
		} );
		elements.tree.append( list );
	}

	function collectionRow( collection ) {
		const row = createElement( 'div', 'uplink-mbe-collection-row' );
		const filter = makeFilterButton( collection.name, collection.count, 'collection', collection.id, collection.parent ? 'category' : 'portfolio' );
		addDropTarget( filter, collection.id );
		row.append( filter );

		if ( config.canManage ) {
			const actions = createElement( 'div', 'uplink-mbe-collection-actions' );
			if ( ! collection.parent ) {
				const add = createElement( 'button', 'button-link', '+' );
				add.type = 'button';
				add.title = config.strings.newSubcollection;
				add.setAttribute( 'aria-label', `${ config.strings.newSubcollection }: ${ collection.name }` );
				add.addEventListener( 'click', () => openCollectionModal( null, collection.id ) );
				actions.append( add );
			}

			const edit = createElement( 'button', 'button-link dashicons dashicons-edit' );
			edit.type = 'button';
			edit.title = config.strings.editCollection;
			edit.setAttribute( 'aria-label', `${ config.strings.editCollection }: ${ collection.name }` );
			edit.addEventListener( 'click', () => openCollectionModal( collection ) );

			const remove = createElement( 'button', 'button-link dashicons dashicons-trash' );
			remove.type = 'button';
			remove.title = config.strings.deleteCollection;
			remove.setAttribute( 'aria-label', `${ config.strings.deleteCollection }: ${ collection.name }` );
			remove.addEventListener( 'click', () => deleteCollection( collection ) );
			actions.append( edit, remove );
			row.append( actions );
		}

		return row;
	}

	function selectFilter( filter, collection ) {
		state.filter = filter;
		state.collection = collection;
		state.page = 1;
		loadState();
	}

	function renderBulkCollections() {
		elements.bulkCollection.replaceChildren();
		const placeholder = createElement( 'option', '', config.strings.chooseCollection );
		placeholder.value = '';
		elements.bulkCollection.append( placeholder );
		state.collections.forEach( ( collection ) => {
			const option = createElement( 'option', '', `${ collection.parent ? '— ' : '' }${ collection.name }` );
			option.value = String( collection.id );
			elements.bulkCollection.append( option );
		} );
		updateBulkCollectionActions();
	}

	function updateBulkCollectionActions() {
		const collectionChosen = Boolean( elements.bulkCollection.value );
		elements.bulkAdd.disabled = ! collectionChosen;
		elements.bulkRemove.disabled = ! collectionChosen;
	}

	function selectMedia( event, media, index ) {
		if ( event.shiftKey && selectionAnchor >= 0 ) {
			if ( ! event.ctrlKey && ! event.metaKey ) {
				state.selected.clear();
			}
			const start = Math.min( selectionAnchor, index );
			const end = Math.max( selectionAnchor, index );
			state.media.slice( start, end + 1 ).forEach( ( item ) => state.selected.add( item.id ) );
		} else if ( state.selected.has( media.id ) ) {
			state.selected.delete( media.id );
		} else {
			state.selected.add( media.id );
		}
		selectionAnchor = index;
		renderGrid();
		updateSelectionTools();
	}

	function renderGrid() {
		elements.grid.replaceChildren();
		if ( ! state.media.length ) {
			elements.grid.append( createElement( 'p', 'uplink-mbe-empty', config.strings.empty ) );
			return;
		}

		state.media.forEach( ( media, mediaIndex ) => {
			const card = createElement( 'article', 'uplink-mbe-media-card' );
			card.draggable = true;
			card.dataset.mediaId = String( media.id );
			card.classList.toggle( 'is-selected', state.selected.has( media.id ) );

			const selectLabel = createElement( 'label', 'uplink-mbe-media-select' );
			const checkbox = document.createElement( 'input' );
			checkbox.type = 'checkbox';
			checkbox.value = String( media.id );
			checkbox.checked = state.selected.has( media.id );
			checkbox.setAttribute( 'aria-label', `Select ${ media.title }` );
			selectLabel.title = config.strings.selectHelp;
			checkbox.addEventListener( 'click', ( event ) => {
				if ( ! event.shiftKey ) {
					return;
				}
				event.preventDefault();
				selectMedia( event, media, mediaIndex );
			} );
			checkbox.addEventListener( 'change', () => {
				if ( checkbox.checked ) {
					state.selected.add( media.id );
				} else {
					state.selected.delete( media.id );
				}
				selectionAnchor = mediaIndex;
				card.classList.toggle( 'is-selected', checkbox.checked );
				updateSelectionTools();
			} );
			selectLabel.append( checkbox, createElement( 'span', 'uplink-mbe-media-select-text', config.strings.selectMedia ) );
			let removeMedia = null;
			if ( media.canDelete ) {
				removeMedia = createElement( 'button', 'uplink-mbe-media-delete dashicons dashicons-trash' );
				removeMedia.type = 'button';
				removeMedia.title = config.strings.deleteMedia;
				removeMedia.setAttribute( 'aria-label', `${ config.strings.deleteMedia }: ${ media.title }` );
				removeMedia.addEventListener( 'click', ( event ) => {
					event.stopPropagation();
					deleteMedia( [ media.id ] );
				} );
			}

			const preview = createElement( 'button', 'uplink-mbe-media-preview' );
			preview.type = 'button';
			preview.classList.toggle( 'is-image', media.isImage );
			preview.setAttribute( 'aria-label', `${ config.strings.attachmentDetails }: ${ media.title }` );
			const image = document.createElement( 'img' );
			image.src = media.thumbnail;
			image.alt = media.alt || '';
			image.loading = 'lazy';
			preview.append( image );
			preview.addEventListener( 'click', ( event ) => activateMedia( event, media, mediaIndex, preview ) );
			card.append( preview );

			const details = createElement( 'div', 'uplink-mbe-media-details' );
			const title = createElement( 'button', 'uplink-mbe-media-title', media.title );
			title.type = 'button';
			title.id = `uplink-mbe-media-title-${ media.id }`;
			card.setAttribute( 'aria-labelledby', title.id );
			title.addEventListener( 'click', ( event ) => activateMedia( event, media, mediaIndex, title ) );
			details.append( title, createElement( 'span', 'uplink-mbe-media-filename', media.filename ) );

			const badges = createElement( 'div', 'uplink-mbe-media-badges' );
			media.collections.forEach( ( id ) => {
				const collection = state.collections.find( ( item ) => item.id === id );
				if ( collection ) {
					badges.append( createElement( 'span', 'uplink-mbe-media-badge', collection.name ) );
				}
			} );
			details.append( badges );
			card.append( details );

			const footer = createElement( 'footer', 'uplink-mbe-media-footer' );
			const footerPrimary = createElement( 'div', 'uplink-mbe-media-footer-primary' );
			footerPrimary.append( selectLabel );
			footer.append( footerPrimary );
			const footerStatus = createElement( 'div', 'uplink-mbe-media-footer-status' );
			if ( media.alt ) {
				const altStatus = createElement( 'span', 'uplink-mbe-alt-status' );
				altStatus.setAttribute( 'role', 'img' );
				altStatus.setAttribute( 'aria-label', config.strings.altTextPresent );
				altStatus.title = config.strings.altTextPresent;
				const altIcon = document.createElement( 'img' );
				altIcon.src = config.altIconUrl;
				altIcon.alt = '';
				altIcon.setAttribute( 'aria-hidden', 'true' );
				altStatus.append( altIcon );
				footerStatus.append( altStatus );
			}
			if ( removeMedia ) {
				footerStatus.append( removeMedia );
			}
			footer.append( footerStatus );
			card.append( footer );

			card.addEventListener( 'dragstart', ( event ) => {
				if ( ! state.selected.has( media.id ) ) {
					state.selected.clear();
					state.selected.add( media.id );
					document.querySelectorAll( '.uplink-mbe-media-card' ).forEach( ( item ) => item.classList.toggle( 'is-selected', item === card ) );
					document.querySelectorAll( '.uplink-mbe-media-select input' ).forEach( ( input ) => {
						input.checked = Number( input.value ) === media.id;
					} );
					updateSelectionTools();
				}
				event.dataTransfer.effectAllowed = 'move';
				event.dataTransfer.setData( 'text/plain', Array.from( state.selected ).join( ',' ) );
			} );

			elements.grid.append( card );
		} );
	}

	function activateMedia( event, media, index, trigger ) {
		if ( ! event.ctrlKey && ! event.metaKey && ! event.shiftKey ) {
			openAttachmentModal( media, trigger );
			return;
		}

		event.preventDefault();
		selectMedia( event, media, index );
	}

	function updateSelectionTools() {
		const count = state.selected.size;
		elements.selectionTools.hidden = 0 === count;
		elements.selectionCount.textContent = `${ count } ${ config.strings.selected }`;
	}

	function renderPagination() {
		elements.pagination.replaceChildren();
		elements.pagination.classList.remove( 'is-infinite-loading' );

		if ( ! config.pagination ) {
			setupInfiniteScroll();
			return;
		}

		if ( infiniteObserver ) {
			infiniteObserver.disconnect();
		}
		if ( state.pagination.pages <= 1 ) {
			return;
		}

		const previous = createElement( 'button', 'button', '‹' );
		previous.type = 'button';
		previous.disabled = state.pagination.page <= 1;
		previous.setAttribute( 'aria-label', 'Previous page' );
		previous.addEventListener( 'click', () => {
			state.page -= 1;
			loadState();
		} );

		const next = createElement( 'button', 'button', '›' );
		next.type = 'button';
		next.disabled = state.pagination.page >= state.pagination.pages;
		next.setAttribute( 'aria-label', 'Next page' );
		next.addEventListener( 'click', () => {
			state.page += 1;
			loadState();
		} );

		elements.pagination.append( previous, createElement( 'span', '', `${ state.pagination.page } / ${ state.pagination.pages }` ), next );
	}

	function setupInfiniteScroll() {
		if ( ! ( 'IntersectionObserver' in window ) ) {
			if ( state.pagination.page < state.pagination.pages ) {
				const more = createElement( 'button', 'button', config.strings.loadingMore );
				more.type = 'button';
				more.addEventListener( 'click', loadNextPage );
				elements.pagination.append( more );
			}
			return;
		}
		if ( ! infiniteObserver ) {
			infiniteObserver = new IntersectionObserver( ( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					loadNextPage();
				}
			}, { rootMargin: '300px 0px' } );
		}
		infiniteObserver.disconnect();
		if ( state.pagination.page < state.pagination.pages ) {
			infiniteObserver.observe( elements.pagination );
		}
	}

	async function loadNextPage() {
		if ( config.pagination || infiniteLoading || state.pagination.page >= state.pagination.pages ) {
			return;
		}

		const generation = loadGeneration;
		infiniteLoading = true;
		elements.pagination.classList.add( 'is-infinite-loading' );
		elements.pagination.textContent = config.strings.loadingMore;
		try {
			const data = await request( 'uplink_mbe_native_state', {
				filter: state.filter,
				collection: state.collection,
				page: state.pagination.page + 1,
				search: state.search,
			} );
			if ( generation !== loadGeneration ) {
				return;
			}
			applyStateData( data, true );
			renderGrid();
			updateSelectionTools();
		} catch ( error ) {
			showNotice( error.message, 'error' );
		} finally {
			infiniteLoading = false;
			renderPagination();
			if ( currentAttachment ) {
				updateAttachmentNavigation();
			}
		}
	}

	async function assignMedia( ids, collection, mode ) {
		try {
			await request( 'uplink_mbe_assign_media', {
				media_ids: JSON.stringify( ids ),
				collection,
				mode,
			} );
			const name = state.collections.find( ( item ) => item.id === Number( collection ) )?.name || config.strings.uncategorized;
			showNotice( 'clear' === mode ? config.strings.clear : `${ 'remove' === mode ? config.strings.remove : config.strings.add }: ${ name }` );
			await loadState();
		} catch ( error ) {
			showNotice( error.message, 'error' );
		}
	}

	function openCollectionModal( collection = null, parent = 0 ) {
		if ( ! config.canManage ) {
			return;
		}
		elements.collectionId.value = collection ? String( collection.id ) : '0';
		elements.collectionName.value = collection ? collection.name : '';
		elements.modalTitle.textContent = collection ? config.strings.editCollection : config.strings.newCollection;
		elements.collectionParent.replaceChildren();

		const top = createElement( 'option', '', config.strings.noParent );
		top.value = '0';
		elements.collectionParent.append( top );
		state.collections.filter( ( item ) => 0 === item.parent && ( ! collection || item.id !== collection.id ) ).forEach( ( item ) => {
			const option = createElement( 'option', '', item.name );
			option.value = String( item.id );
			elements.collectionParent.append( option );
		} );
		elements.collectionParent.value = String( collection ? collection.parent : parent );

		elements.modal.hidden = false;
		document.body.classList.add( 'uplink-mbe-modal-open' );
		window.setTimeout( () => elements.collectionName.focus(), 0 );
	}

	function closeCollectionModal() {
		elements.modal.hidden = true;
		document.body.classList.remove( 'uplink-mbe-modal-open' );
	}

	function openAttachmentModal( media, trigger ) {
		attachmentTrigger = trigger;
		showAttachment( media );
		elements.attachmentModal.hidden = false;
		document.body.classList.add( 'uplink-mbe-modal-open' );
		window.setTimeout( () => elements.attachmentModal.querySelector( '[data-attachment-close]' ).focus(), 0 );
	}

	function showAttachment( media ) {
		currentAttachment = media;
		clearAttachmentNotice();
		elements.attachmentPreview.replaceChildren();
		const image = document.createElement( 'img' );
		image.src = media.isImage ? ( media.url || media.thumbnail ) : media.thumbnail;
		image.alt = media.alt || '';
		elements.attachmentPreview.append( image );
		elements.attachmentTitle.textContent = media.title;
		elements.attachmentPath.textContent = media.filePath || media.filename;
		elements.attachmentType.textContent = media.fileType || '—';
		elements.attachmentSize.textContent = media.fileSize || '—';
		elements.attachmentId.textContent = `ID ${ media.id }`;
		elements.attachmentAlt.value = media.alt || '';
		elements.attachmentDimensions.textContent = media.dimensions || '—';
		elements.attachmentCollections.replaceChildren();

		const names = media.collections.map( ( id ) => state.collections.find( ( item ) => item.id === id )?.name ).filter( Boolean );
		if ( names.length ) {
			names.forEach( ( name ) => elements.attachmentCollections.append( createElement( 'span', 'uplink-mbe-media-badge', name ) ) );
		} else {
			elements.attachmentCollections.textContent = config.strings.uncategorized;
		}

		elements.attachmentEdit.href = media.editUrl || media.url;
		elements.attachmentEdit.hidden = ! ( media.editUrl || media.url );
		elements.attachmentDelete.hidden = ! media.canDelete;
		updateAttachmentNavigation();
	}

	async function deleteMedia( ids, fromModal = false ) {
		if ( ! ids.length ) {
			return;
		}
		const message = 1 === ids.length
			? config.strings.confirmDeleteMedia
			: config.strings.confirmDeleteMediaBulk.replace( '%d', String( ids.length ) );
		if ( ! window.confirm( message ) ) {
			return;
		}

		try {
			const data = await request( 'uplink_mbe_delete_media', { media_ids: JSON.stringify( ids ) } );
			if ( fromModal ) {
				closeAttachmentModal();
			}
			state.selected.clear();
			selectionAnchor = -1;
			state.page = 1;
			showNotice( data.failed?.length ? config.strings.deletedMediaPartial : config.strings.deletedMedia, data.failed?.length ? 'warning' : 'success' );
			await loadState();
		} catch ( error ) {
			if ( fromModal ) {
				showAttachmentNotice( error.message, 'error' );
			} else {
				showNotice( error.message, 'error' );
			}
		}
	}

	function updateAttachmentNavigation() {
		const index = currentAttachment ? state.media.findIndex( ( media ) => media.id === currentAttachment.id ) : -1;
		const pageSize = Number( config.pageSize ) || 40;
		const absoluteIndex = index < 0 ? 0 : ( config.pagination ? ( ( state.pagination.page - 1 ) * pageSize ) + index : index );
		const total = Number( state.pagination.total ) || state.media.length;
		elements.attachmentPosition.textContent = total ? `${ absoluteIndex + 1 } of ${ total }` : '';
		elements.attachmentPrevious.disabled = attachmentNavigationBusy || absoluteIndex <= 0;
		elements.attachmentNext.disabled = attachmentNavigationBusy || infiniteLoading || absoluteIndex >= total - 1;
	}

	async function navigateAttachment( direction ) {
		if ( attachmentNavigationBusy || ! currentAttachment ) {
			return;
		}

		if ( elements.attachmentAlt.value !== ( currentAttachment.alt || '' ) ) {
			const saved = await saveAttachmentAlt( false );
			if ( ! saved ) {
				return;
			}
		}

		const index = state.media.findIndex( ( media ) => media.id === currentAttachment.id );
		const adjacent = index + direction;
		if ( adjacent >= 0 && adjacent < state.media.length ) {
			showAttachment( state.media[ adjacent ] );
			return;
		}

		if ( ! config.pagination && direction < 0 ) {
			return;
		}

		const targetPage = state.pagination.page + direction;
		if ( targetPage < 1 || targetPage > state.pagination.pages ) {
			return;
		}

		attachmentNavigationBusy = true;
		updateAttachmentNavigation();
		try {
			const data = await request( 'uplink_mbe_native_state', {
				filter: state.filter,
				collection: state.collection,
				page: targetPage,
				search: state.search,
			} );
			const previousLength = state.media.length;
			applyStateData( data, ! config.pagination );
			if ( config.pagination ) {
				state.selected.clear();
				render();
			} else {
				renderGrid();
				renderPagination();
				updateSelectionTools();
			}
			const target = config.pagination
				? ( direction > 0 ? state.media[ 0 ] : state.media[ state.media.length - 1 ] )
				: state.media[ previousLength ];
			if ( target ) {
				showAttachment( target );
			}
		} catch ( error ) {
			showAttachmentNotice( error.message, 'error' );
		} finally {
			attachmentNavigationBusy = false;
			updateAttachmentNavigation();
		}
	}

	function closeAttachmentModal() {
		clearAttachmentNotice();
		elements.attachmentModal.hidden = true;
		document.body.classList.remove( 'uplink-mbe-modal-open' );
		if ( attachmentTrigger ) {
			attachmentTrigger.focus();
		}
		attachmentTrigger = null;
		currentAttachment = null;
	}

	async function saveAttachmentAlt( announce = true ) {
		if ( ! currentAttachment ) {
			return false;
		}
		try {
			const data = await request( 'uplink_mbe_update_attachment', {
				attachment_id: currentAttachment.id,
				alt_text: elements.attachmentAlt.value,
			} );
			currentAttachment.alt = data.alt || '';
			const cardImage = elements.grid.querySelector( `[data-media-id="${ currentAttachment.id }"] .uplink-mbe-media-preview img` );
			if ( cardImage ) {
				cardImage.alt = currentAttachment.alt;
			}
			if ( announce ) {
				showAttachmentNotice( config.strings.attachmentSaved );
			}
			return true;
		} catch ( error ) {
			showAttachmentNotice( error.message, 'error' );
			return false;
		}
	}

	async function copyAttachmentPath() {
		try {
			await navigator.clipboard.writeText( elements.attachmentPath.textContent );
			showAttachmentNotice( config.strings.copied );
		} catch ( error ) {
			showAttachmentNotice( config.strings.error, 'error' );
		}
	}

	async function saveCollection( event ) {
		event.preventDefault();
		try {
			await request( 'uplink_mbe_save_collection', {
				term_id: elements.collectionId.value,
				name: elements.collectionName.value,
				parent: elements.collectionParent.value,
			} );
			closeCollectionModal();
			showNotice( config.strings.saveCollection );
			await loadState();
		} catch ( error ) {
			showNotice( error.message, 'error' );
		}
	}

	async function deleteCollection( collection ) {
		const message = config.deletionSync ? config.strings.confirmDeleteSynced : config.strings.confirmDelete;
		if ( ! window.confirm( message ) ) {
			return;
		}
		try {
			await request( 'uplink_mbe_delete_collection', { term_id: collection.id } );
			if ( state.collection === collection.id ) {
				state.filter = 'all';
				state.collection = 0;
			}
			showNotice( config.strings.deleteCollection );
			await loadState();
		} catch ( error ) {
			showNotice( error.message, 'error' );
		}
	}

	elements.searchForm.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		state.search = elements.searchInput.value.trim();
		state.page = 1;
		loadState();
	} );

	elements.bulkAdd.addEventListener( 'click', () => {
		if ( elements.bulkCollection.value ) {
			assignMedia( Array.from( state.selected ), Number( elements.bulkCollection.value ), 'add' );
		}
	} );
	elements.bulkRemove.addEventListener( 'click', () => {
		if ( elements.bulkCollection.value ) {
			assignMedia( Array.from( state.selected ), Number( elements.bulkCollection.value ), 'remove' );
		}
	} );
	elements.bulkCollection.addEventListener( 'change', updateBulkCollectionActions );
	elements.bulkClear.addEventListener( 'click', () => assignMedia( Array.from( state.selected ), 0, 'clear' ) );
	elements.bulkDeselect.addEventListener( 'click', () => {
		state.selected.clear();
		selectionAnchor = -1;
		renderGrid();
		updateSelectionTools();
	} );
	elements.bulkDelete.addEventListener( 'click', () => deleteMedia( Array.from( state.selected ) ) );
	if ( elements.newCollection ) {
		elements.newCollection.addEventListener( 'click', () => openCollectionModal() );
	}
	elements.collectionForm.addEventListener( 'submit', saveCollection );
	elements.attachmentSaveAlt.addEventListener( 'click', saveAttachmentAlt );
	elements.gridSize.addEventListener( 'input', () => applyGridSize( elements.gridSize.value ) );
	elements.infoToggle.addEventListener( 'click', toggleInfoPopup );
	document.addEventListener( 'click', ( event ) => {
		if ( ! elements.infoPopup.hidden && ! event.target.closest( '.uplink-mbe-native-title-group' ) ) {
			closeInfoPopup();
		}
	} );
	elements.attachmentCopy.addEventListener( 'click', copyAttachmentPath );
	elements.attachmentDelete.addEventListener( 'click', () => currentAttachment && deleteMedia( [ currentAttachment.id ], true ) );
	elements.attachmentPrevious.addEventListener( 'click', () => navigateAttachment( -1 ) );
	elements.attachmentNext.addEventListener( 'click', () => navigateAttachment( 1 ) );
	elements.modal.querySelectorAll( '[data-modal-close]' ).forEach( ( button ) => button.addEventListener( 'click', closeCollectionModal ) );
	elements.attachmentModal.querySelectorAll( '[data-attachment-close]' ).forEach( ( button ) => button.addEventListener( 'click', closeAttachmentModal ) );
	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && ! elements.infoPopup.hidden ) {
			closeInfoPopup( true );
			return;
		}
		const editing = event.target.matches?.( 'input, textarea, select, [contenteditable="true"]' );
		if ( ! elements.attachmentModal.hidden && ! editing && ( 'ArrowLeft' === event.key || 'ArrowRight' === event.key ) ) {
			event.preventDefault();
			navigateAttachment( 'ArrowLeft' === event.key ? -1 : 1 );
			return;
		}
		if ( 'Escape' === event.key ) {
			if ( ! elements.attachmentModal.hidden ) {
				closeAttachmentModal();
			} else if ( ! elements.modal.hidden ) {
				closeCollectionModal();
			}
		}
	} );

	if ( elements.upload && window.wp?.media ) {
		elements.upload.addEventListener( 'click', () => {
			const frame = window.wp.media( {
				title: config.strings.upload,
				button: { text: config.strings.finishUpload },
				multiple: true,
			} );
			frame.on( 'open', () => {
				document.body.classList.add( 'uplink-mbe-upload-only' );
				window.setTimeout( () => frame.content.mode( 'upload' ), 0 );
			} );
			frame.on( 'close', () => document.body.classList.remove( 'uplink-mbe-upload-only' ) );
			frame.on( 'select', async () => {
				document.body.classList.remove( 'uplink-mbe-upload-only' );
				const ids = frame.state().get( 'selection' ).map( ( attachment ) => attachment.id );
				if ( ids.length && 'collection' === state.filter && state.collection ) {
					await assignMedia( ids, state.collection, 'add' );
				} else {
					await loadState();
				}
			} );
			frame.open();
		} );
	}

	let savedGridSize = 240;
	try {
		savedGridSize = Number( window.localStorage.getItem( 'uplinkMbeGridSize' ) ) || 240;
	} catch ( error ) {
		// Use the 240px default when browser storage is unavailable.
	}
	applyGridSize( savedGridSize, false );
	loadState();
}() );
