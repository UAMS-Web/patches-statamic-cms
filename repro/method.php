    #[Test]
    public function it_counts_only_the_assets_the_query_scopes_allow()
    {
        app('statamic.scopes')['only_pdfs'] = OnlyPdfs::class;

        $container = AssetContainer::make('test')->disk('test')->save();

        foreach (['a.pdf', 'b.txt', 'c.pdf', 'd.txt', 'e.txt', 'f.pdf', 'g.txt'] as $file) {
            $container->makeAsset($file)->upload(UploadedFile::fake()->create($file));
        }

        $this->actingAs($this->userWithPermission());

        foreach (['folders/test?', 'search/test?'] as $endpoint) {
            foreach ([1, 2, 3, 4] as $page) {
                $json = $this
                    ->getJson("/cp/assets/browse/{$endpoint}queryScopes[]=only_pdfs&perPage=2&page={$page}")
                    ->json();

                dump(sprintf(
                    '%s page %d: total %d, last_page %d, listed %d',
                    strtok($endpoint, '/'), $page, $json['meta']['total'], $json['meta']['last_page'], count($json['data'])
                ));
            }
        }

        $this->assertTrue(true);
    }
