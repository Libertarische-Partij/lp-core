/* Mediakiezer voor de LP instellingen. */
jQuery(function ($) {
	$(document).on('click', '.lp-media__select', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('.lp-media');
		var frame = wp.media({ title: 'Kies een afbeelding', library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var src = (a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url);
			$wrap.find('input[type=hidden]').val(a.id);
			$wrap.find('.lp-media__preview').html($('<img>', { src: src, alt: '', style: 'max-width:150px;height:auto' }));
			$wrap.find('.lp-media__remove').prop('hidden', false);
		});
		frame.open();
	});
	$(document).on('click', '.lp-media__remove', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('.lp-media');
		$wrap.find('input[type=hidden]').val('');
		$wrap.find('.lp-media__preview').empty();
		$(this).prop('hidden', true);
	});
});
