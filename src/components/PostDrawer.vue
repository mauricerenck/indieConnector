<template>
    <k-drawer v-bind="$props">
        <div class="indieconnector-response-drawer">
            <k-box theme="text">
                <k-text v-html="post.postContent" />
            </k-box>

            <div v-if="isLoading">Loading</div>
            <div v-else>
                <details :open="likeResponses.length < 45">
                    <summary> {{ likeResponses.length }} Likes </summary>
                    <div class="avatar-list">
                        <a
                            v-for="value in likeResponses"
                            :key="value.id"
                            :href="value.source_profile_url"
                            target="_blank"
                        >
                            <img :src="value.source_avatar" :alt="value.source_name" :title="value.source_name" />
                        </a>
                    </div>
                </details>

                <details :open="repostResponses.length < 45">
                    <summary> {{ repostResponses.length }} Reposts </summary>
                    <div class="avatar-list">
                        <a
                            v-for="value in repostResponses"
                            :key="value.id"
                            :href="value.source_profile_url"
                            target="_blank"
                        >
                            <img :src="value.source_avatar" :alt="value.source_name" :title="value.source_name" />
                        </a>
                    </div>
                </details>

                <details open>
                    <summary>{{ replyResponses.length }} Replies</summary>
                    <NestedResponses
                        :items="this.replyResponses"
                        :parentId="post.externalId"
                        :postId="post.externalId"
                    />
                </details>

                <details open>
                    <summary>{{ quoteResponses.length }} Quotes</summary>
                    <NestedResponses
                        :items="this.quoteResponses"
                        :parentId="post.externalId"
                        :postId="post.externalId"
                    />
                </details>
            </div>

            <div class="actions">
                <k-button
                    key="stop"
                    theme="red"
                    variant="filled"
                    icon="cancel"
                    v-if="this.isPaused === false"
                    @click="() => this.pauseCollection()"
                >
                    Stop collecting responses
                </k-button>
                <k-button key="continue" theme="green" variant="filled" icon="play" v-else @click="resumeCollection">
                    Resume collecting responses
                </k-button>
            </div>
        </div>
    </k-drawer>
</template>

<script>
export default {
    mixins: ['drawer'],
    props: {
        post: {
            type: Object,
            default: {},
        },
    },
    data() {
        this.getResponses()
        return {
            isSending: false,
            isLoading: true,
            responses: [],
        }
    },
    computed: {
        likeResponses() {
            return this.responses.filter(resp => resp.response_type === 'like-of')
        },
        repostResponses() {
            return this.responses.filter(resp => resp.response_type === 'repost-of')
        },
        replyResponses() {
            return this.responses.filter(resp => resp.response_type === 'in-reply-to')
        },
        quoteResponses() {
            return this.responses.filter(resp => resp.response_type === 'mention-of')
        },
        isPaused() {
            return this.post.active == 0
        },
    },

    mounted() {
        this.getResponses()
    },
    methods: {
        getResponses() {
            panel.api.get(`indieconnector/responses/drawer/${this.post.id}`).then(response => {
                this.responses = response
                this.isLoading = false
            })
        },
        pauseCollection() {
            panel.api
                .post(`indieconnector/responses/togglePause`, {
                    postId: this.post.id,
                    activeState: false,
                })
                .then(_response => {
                    this.post.active = 0
                })
        },
        resumeCollection() {
            panel.api
                .post(`indieconnector/responses/togglePause`, {
                    postId: this.post.id,
                    activeState: true,
                })
                .then(_response => {
                    this.post.active = 1
                })
        },
        likeResponse(id, service) {
            panel.api.post(`indieconnector/responses/like`, {
                postId: id,
                service: service,
            })
        },
    },
}
</script>

<style lang="css">
.indieconnector-response-drawer {
    details {
        margin-top: var(--spacing-8);
    }
    summary {
        font-weight: var(--font-bold);
        font-size: var(--text-md);
        margin-bottom: var(--spacing-4);
    }

    h4 {
        margin-top: var(--spacing-8);
        margin-bottom: var(--spacing-4);
    }

    .actions {
        margin: var(--spacing-8) 0;
    }

    .avatar-list {
        display: flex;
        gap: var(--spacing-2);
        flex-wrap: wrap;

        img {
            width: 60px;
            border-radius: var(--rounded-md);
        }
    }
}
</style>
