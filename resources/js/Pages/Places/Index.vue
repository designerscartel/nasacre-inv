<template>
    <app-layout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">RE Hubs</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white shadow-xl sm:rounded-lg overflow-hidden">
                    <div class="p-6 sm:px-8 border-b border-gray-200">
                        <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                            <div>
                                <h1 class="text-2xl">RE Hubs</h1>
                                <p class="mt-1 text-sm text-gray-500">Manage places of interest, school speakers and the regions they serve.</p>
                            </div>
                            <div class="mt-4 md:mt-0 flex items-center space-x-3">
                                <a href="/religions" class="text-sm text-gray-600 hover:text-gray-900">Manage religions</a>
                                <a href="/regions" class="text-sm text-gray-600 hover:text-gray-900">Manage regions</a>
                                <inertia-link href="/places/create" class="bg-gray-800 hover:bg-gray-700 text-xs text-white font-semibold py-2 px-4 rounded">Add entry</inertia-link>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-col gap-4 md:flex-row md:items-end">
                            <div class="flex-1">
                                <label for="place-search" class="block text-sm font-medium text-gray-700">Find an entry</label>
                                <input id="place-search" v-model="search" type="search"
                                       placeholder="Search by name, religion, contact or email"
                                       class="form-input mt-1 block w-full rounded-md shadow-sm" />
                            </div>
                            <div class="md:w-64">
                                <label for="place-region" class="block text-sm font-medium text-gray-700">Region</label>
                                <select id="place-region" v-model="region" class="form-select mt-1 block w-full rounded-md shadow-sm" @change="filter">
                                    <option value="">All regions</option>
                                    <option v-for="option in regions" :key="option.id" :value="option.id">{{ option.title }}</option>
                                </select>
                            </div>
                            <div class="md:w-56">
                                <label for="place-type" class="block text-sm font-medium text-gray-700">Type</label>
                                <select id="place-type" v-model="type" class="form-select mt-1 block w-full rounded-md shadow-sm" @change="filter">
                                    <option value="">All types</option>
                                    <option value="poi">Places of interest</option>
                                    <option value="speaker">School speakers</option>
                                </select>
                            </div>
                            <div class="md:w-48">
                                <label for="place-status" class="block text-sm font-medium text-gray-700">Status</label>
                                <select id="place-status" v-model="status" class="form-select mt-1 block w-full rounded-md shadow-sm" @change="filter">
                                    <option value="">All statuses</option>
                                    <option value="live">Live</option>
                                    <option value="draft">Draft</option>
                                </select>
                            </div>
                        </div>
                        <p class="text-sm text-gray-500 mt-2">
                            {{ places.total }} result<span v-if="places.total !== 1">s</span>
                            <span v-if="draftCount"> · {{ draftCount }} draft<span v-if="draftCount !== 1">s</span> waiting for review. Tick <strong>Live</strong> to publish an entry.</span>
                        </p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table-auto w-full min-w-full">
                            <thead class="bg-gray-50 text-left text-sm text-gray-600">
                                <tr>
                                    <th class="px-4 py-3 text-center">Live</th>
                                    <th class="px-6 py-3">Entry</th>
                                    <th class="px-4 py-3">Type</th>
                                    <th class="px-4 py-3">Religion</th>
                                    <th class="px-4 py-3">Regions</th>
                                    <th class="px-4 py-3">Contact</th>
                                    <th class="px-6 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="place in places.data" :key="place.id" class="border-t align-top">
                                    <td class="px-4 py-4 text-center">
                                        <input type="checkbox" class="rounded border-gray-300 h-5 w-5 cursor-pointer"
                                               :checked="!place.do_not_list"
                                               :aria-label="'Live on website: ' + place.name"
                                               @change="setLive(place, $event.target.checked)" />
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="font-medium">{{ place.name }}</div>
                                        <span v-if="place.do_not_list" class="inline-block mt-1 rounded bg-yellow-100 px-2 py-1 text-xs text-yellow-800">Draft</span>
                                        <span v-if="place.do_not_list && spreadsheetFlag(place)" class="inline-block mt-1 rounded bg-red-100 px-2 py-1 text-xs text-red-700"
                                              title="Status from the RE Hubs spreadsheet">Spreadsheet: {{ spreadsheetFlag(place) }}</span>
                                    </td>
                                    <td class="px-4 py-4 text-sm">
                                        <span v-if="place.is_place_of_interest" class="inline-block mr-1 mb-1 rounded bg-blue-100 px-2 py-1 text-xs text-blue-700">Place of interest</span>
                                        <span v-if="place.is_school_speaker" class="inline-block mb-1 rounded bg-green-100 px-2 py-1 text-xs text-green-700">School speaker</span>
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-600">{{ place.religion ? place.religion.name : '—' }}</td>
                                    <td class="px-4 py-4 text-sm text-gray-600">
                                        <span v-for="(placeRegion, index) in place.regions" :key="placeRegion.id">{{ index ? ', ' : '' }}{{ placeRegion.title }}</span>
                                    </td>
                                    <td class="px-4 py-4 text-sm text-gray-600">
                                        <div>{{ place.contact_name || '—' }}</div>
                                        <a v-if="place.organisation_email" :href="'mailto:' + place.organisation_email" class="text-blue-600">{{ place.organisation_email }}</a>
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm whitespace-no-wrap">
                                        <inertia-link :href="'/places/' + place.id + '/edit'" class="mr-4 text-gray-700 hover:text-black">Edit</inertia-link>
                                        <button class="text-red-600 hover:text-red-800" @click="destroy(place)">Delete</button>
                                    </td>
                                </tr>
                                <tr v-if="!places.data.length">
                                    <td colspan="7" class="px-6 py-10 text-center text-gray-500">No RE Hub entries match these filters.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="places.links.length > 3" class="p-6 flex flex-wrap gap-2 border-t">
                        <a v-for="link in places.links" :key="link.label" :href="link.url || '#'" v-html="link.label"
                           class="px-3 py-2 text-sm rounded border" :class="{ 'bg-gray-800 text-white': link.active, 'text-gray-400 pointer-events-none': !link.url }"></a>
                    </div>
                </div>
            </div>
        </div>

    </app-layout>
</template>

<script>
import AppLayout from './../../Layouts/AppLayout'
import debounce from 'lodash/debounce'

export default {
    props: ['places', 'regions', 'religions', 'filters', 'draftCount'],
    components: { AppLayout },
    data() {
        return {
            search: this.filters.search,
            region: this.filters.region,
            type: this.filters.type,
            status: this.filters.status,
        }
    },
    watch: {
        search: debounce(function () {
            this.filter()
        }, 300),
    },
    methods: {
        filter() {
            const data = {}
            if (this.search) data.search = this.search
            if (this.region) data.region = this.region
            if (this.type) data.type = this.type
            if (this.status) data.status = this.status

            this.$inertia.replace('/places', {
                data,
                preserveScroll: true,
                preserveState: true,
            })
        },
        setLive(place, live) {
            this.$inertia.patch('/places/' + place.id + '/live', { live }, {
                preserveScroll: true,
                preserveState: true,
            })
        },
        spreadsheetFlag(place) {
            const value = (place.spreadsheet_status || '').trim()
            return value && value.toLowerCase() !== 'add' ? value.toUpperCase() : ''
        },
        destroy(place) {
            if (!window.confirm('Delete ' + place.name + '?')) return
            this.$inertia.delete('/places/' + place.id, { preserveScroll: true })
        },
    },
}
</script>

