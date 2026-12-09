jQuery(".oes-lodlink").on("click", function (event) {

    event.preventDefault();

    const $link = jQuery(this);
    const api = $link.data("api");
    const id = $link.data("lod_id");
    const boxID = $link.data("box_id");
    const additional = $link.data("additional");

    // All boxes sharing the class that still contains only the spinner
    const $boxes = jQuery(".oes-lod-box-" + boxID).filter(function () {
        const $children = jQuery(this).children();
        return $children.length === 1 && $children.first().is("img.oes-spinner");
    });

    if (!$boxes.length) {
        return;
    }

    const params = {
        api: api,
        lod_id: id,
        box_id: boxID,
        additional: additional,
    };

    // Only the spinners inside the boxes being loaded
    const $spinners = $boxes.find(".oes-spinner");
    $spinners.show();

    jQuery.ajax({
        type: "POST",
        url: oesLodAJAX.ajax_url,
        data: {
            action: "oes_lod_box",
            nonce: oesLodAJAX.ajax_nonce,
            param: params,
            date_locale: oesLodAJAX.date_locale
        }
    }).done(function (data) {

        $spinners.hide();

        jQuery(".oes-lod-box-" + data.box_id).html(data.html);

    }).fail(function (jqXHR, textStatus, errorThrown) {

        $spinners.hide();
        console.error("OES LOD request failed:", textStatus, errorThrown);
    });
});