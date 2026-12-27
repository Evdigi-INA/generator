{{-- Table Type (index type) selector, shown for web/simple generator forms only. --}}
<div class="col-12 col-md-3">
    <p class="mb-2">{{ __(key: 'Table Type') }}</p>
    <div class="form-check mb-1">
        <input class="form-check-input" type="radio" name="index_type" id="index-type-datatables"
            value="datatables" @checked(old(key: 'index_type', default: 'datatables') == 'datatables')>
        <label class="form-check-label text-nowrap" for="index-type-datatables">Datatable</label>
    </div>
    <div class="form-check mb-0">
        <input class="form-check-input" type="radio" name="index_type" id="index-type-pagination"
            value="pagination" @checked(old(key: 'index_type', default: 'datatables') == 'pagination')>
        <label class="form-check-label text-nowrap" for="index-type-pagination">Pagination</label>
    </div>
</div>
